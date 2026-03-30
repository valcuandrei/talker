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


class UtteranceEmbeddingService:
    def __init__(self) -> None:
        self._bundle = torchaudio.pipelines.HUBERT_BASE
        self._model = None

    @property
    def model(self):
        if self._model is None:
            self._model = self._bundle.get_model().eval()

        return self._model

    @property
    def model_name(self) -> str:
        return "hubert-base-ls960"

    @property
    def provider_name(self) -> str:
        return "torchaudio"

    @property
    def embedding_dimension(self) -> int:
        return int(self._bundle._params["encoder_embed_dim"])

    def embed_file(self, audio_path: Path) -> tuple[list[float], int | None]:
        waveform, sample_rate = load_waveform(audio_path)
        waveform, sample_rate, duration_ms = normalize_waveform(
            waveform,
            sample_rate,
            self._bundle.sample_rate,
        )

        with torch.inference_mode():
            features, _ = self.model.extract_features(waveform)

        embedding = features[-1].mean(dim=1).squeeze(0)
        embedding = torch.nn.functional.normalize(embedding, dim=0)

        return embedding.detach().cpu().tolist(), duration_ms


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
        waveform, sample_rate = load_waveform(audio_path)
        waveform, sample_rate, duration_ms = normalize_waveform(
            waveform,
            sample_rate,
            TARGET_SAMPLE_RATE,
        )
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
utterance_service = UtteranceEmbeddingService()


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


@app.post("/embed-utterance")
async def embed_utterance(audio: UploadFile = File(...)) -> dict[str, object]:
    embedding, duration_ms = await embed_upload(audio, utterance=True)

    return {
        "embedding": embedding,
        "duration_ms": duration_ms,
        "dimensions": utterance_service.embedding_dimension,
        "provider": utterance_service.provider_name,
        "model": utterance_service.model_name,
    }


@app.post("/average-embeddings")
async def average_embeddings(payload: AverageEmbeddingsRequest) -> dict[str, object]:
    try:
        embedding = service.average(payload.embeddings)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc

    return {"embedding": embedding}


def load_waveform(audio_path: Path) -> tuple[torch.Tensor, int]:
    waveform, sample_rate = sf.read(str(audio_path), always_2d=True, dtype="float32")
    waveform = torch.from_numpy(waveform).transpose(0, 1)

    if waveform.numel() == 0:
        raise ValueError("The uploaded audio was empty.")

    return waveform, sample_rate


def normalize_waveform(
    waveform: torch.Tensor,
    sample_rate: int,
    target_sample_rate: int,
) -> tuple[torch.Tensor, int, int | None]:
    if waveform.shape[0] > 1:
        waveform = waveform.mean(dim=0, keepdim=True)

    if sample_rate != target_sample_rate:
        waveform = torchaudio.functional.resample(waveform, sample_rate, target_sample_rate)
        sample_rate = target_sample_rate

    duration_ms = int((waveform.shape[-1] / sample_rate) * 1000) if sample_rate > 0 else None

    return waveform, sample_rate, duration_ms


async def embed_upload(audio: UploadFile, utterance: bool = False) -> tuple[list[float], int | None]:
    suffix = Path(audio.filename or "sample.wav").suffix or ".wav"

    with tempfile.NamedTemporaryFile(delete=False, suffix=suffix) as handle:
        handle.write(await audio.read())
        temp_path = Path(handle.name)

    try:
        if utterance:
            return utterance_service.embed_file(temp_path)

        return service.embed_file(temp_path)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc
    finally:
        temp_path.unlink(missing_ok=True)
