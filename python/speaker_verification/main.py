from __future__ import annotations

import json
import tempfile
from pathlib import Path
from typing import List

import soundfile as sf
import torch
import torchaudio
from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from pydantic import BaseModel, Field
from speechbrain.inference.speaker import EncoderClassifier


TARGET_SAMPLE_RATE = 16000


class AverageEmbeddingsRequest(BaseModel):
    embeddings: List[List[float]] = Field(default_factory=list)


class SpeakerEmbeddingService:
    def __init__(self) -> None:
        self._classifier: EncoderClassifier | None = None

    @property
    def classifier(self) -> EncoderClassifier:
        if self._classifier is None:
            self._classifier = EncoderClassifier.from_hparams(
                source="speechbrain/spkrec-ecapa-voxceleb",
                savedir="pretrained_models/spkrec-ecapa-voxceleb",
                run_opts={"device": "cpu"},
            )

        return self._classifier

    def embed_file(self, audio_path: Path) -> tuple[list[float], int | None]:
        waveform, sample_rate = sf.read(str(audio_path), always_2d=True, dtype="float32")
        waveform = torch.from_numpy(waveform).transpose(0, 1)

        if waveform.numel() == 0:
            raise ValueError("The uploaded audio was empty.")

        if waveform.shape[0] > 1:
            waveform = waveform.mean(dim=0, keepdim=True)

        if sample_rate != TARGET_SAMPLE_RATE:
            waveform = torchaudio.functional.resample(waveform, sample_rate, TARGET_SAMPLE_RATE)
            sample_rate = TARGET_SAMPLE_RATE

        duration_ms = int((waveform.shape[-1] / sample_rate) * 1000) if sample_rate > 0 else None
        embedding = self.classifier.encode_batch(waveform).squeeze().detach().cpu()

        return embedding.tolist(), duration_ms

    def average(self, embeddings: list[list[float]]) -> list[float]:
        if not embeddings:
            raise ValueError("At least one embedding is required.")

        tensor = torch.tensor(embeddings, dtype=torch.float32)
        if tensor.ndim != 2 or tensor.shape[1] == 0:
            raise ValueError("Embeddings must all have the same non-zero dimension.")

        return tensor.mean(dim=0).tolist()

    def similarity(self, left: list[float], right: list[float]) -> float:
        if not left or not right or len(left) != len(right):
            raise ValueError("Embeddings must be non-empty and have the same dimension.")

        left_tensor = torch.tensor(left, dtype=torch.float32)
        right_tensor = torch.tensor(right, dtype=torch.float32)

        left_norm = torch.linalg.norm(left_tensor)
        right_norm = torch.linalg.norm(right_tensor)

        if left_norm.item() == 0.0 or right_norm.item() == 0.0:
            return 0.0

        return float(torch.dot(left_tensor, right_tensor) / (left_norm * right_norm))


app = FastAPI(title="Talker Speaker Verification")
service = SpeakerEmbeddingService()


@app.post("/health")
async def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/embed")
async def embed(audio: UploadFile = File(...)) -> dict[str, object]:
    embedding, duration_ms = await embed_upload(audio)

    return {
        "embedding": embedding,
        "duration_ms": duration_ms,
        "provider": "speechbrain",
        "model": "spkrec-ecapa-voxceleb",
    }


@app.post("/verify")
async def verify(
    audio: UploadFile = File(...),
    reference_embedding: str = Form(...),
) -> dict[str, object]:
    utterance_embedding, duration_ms = await embed_upload(audio)

    try:
        reference = [float(value) for value in json.loads(reference_embedding)]
    except json.JSONDecodeError as exc:
        raise HTTPException(status_code=422, detail="reference_embedding must be valid JSON.") from exc

    try:
        similarity = service.similarity(reference, utterance_embedding)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc

    return {
        "similarity": similarity,
        "utterance_embedding": utterance_embedding,
        "duration_ms": duration_ms,
        "provider": "speechbrain",
        "model": "spkrec-ecapa-voxceleb",
    }


@app.post("/average-embeddings")
async def average_embeddings(payload: AverageEmbeddingsRequest) -> dict[str, object]:
    try:
        embedding = service.average(payload.embeddings)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc

    return {"embedding": embedding}


async def embed_upload(audio: UploadFile) -> tuple[list[float], int | None]:
    suffix = Path(audio.filename or "sample.wav").suffix or ".wav"

    with tempfile.NamedTemporaryFile(delete=False, suffix=suffix) as handle:
        handle.write(await audio.read())
        temp_path = Path(handle.name)

    try:
        return service.embed_file(temp_path)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc
    finally:
        temp_path.unlink(missing_ok=True)
