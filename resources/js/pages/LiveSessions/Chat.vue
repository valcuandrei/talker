<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Mic, Radio, Square, Trash2 } from 'lucide-vue-next';
import DeleteTrainingMessageController from '@/actions/App/Http/Controllers/Api/DeleteTrainingMessageController';
import LiveSessionTurnController from '@/actions/App/Http/Controllers/Api/LiveSessionTurnController';
import TrainingExampleController from '@/actions/App/Http/Controllers/Api/TrainingExampleController';
import ShowLiveSessionChatController from '@/actions/App/Http/Controllers/LiveSessions/ShowLiveSessionChatController';
import ShowLiveSessionIndexController from '@/actions/App/Http/Controllers/LiveSessions/ShowLiveSessionIndexController';
import { getSpeakAloudLanguageCode, getSpeakAloudText } from '@/pages/live-session/tts';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import UserSpeechTurnCard from '@/components/conversation/UserSpeechTurnCard.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type ConfirmationType = 'pending' | 'accepted' | 'corrected';
type SpeakerType = 'user' | 'other' | 'unknown';
type ProcessingStage = 'transcribing' | 'speaker-detection' | 'interpretation';

type LanguageOption = {
    id: number;
    code: string;
    name: string;
    native_name: string;
    flag_emoji: string | null;
};

type ChatSuccess = {
    session_id: number;
    session_language_id: number | null;
    raw_transcript: string;
    transcript_confidence: number | null;
    interpreted_text: string | null;
    audio_path: string | null;
    speaker_type: SpeakerType;
    speaker_confidence: number | null;
    user_message: {
        id: number;
        created_at: string | null;
        content: string;
        language_id: number | null;
        is_corrected: boolean;
        confirmation_type: ConfirmationType | null;
        transcript_confidence: number | null;
        speaker_type: SpeakerType | null;
        speaker_confidence: number | null;
        speaker_decision_score: number | null;
        speaker_user_threshold: number | null;
        speaker_unknown_threshold: number | null;
        retrieval_examples_used: number;
        retrieval_source: 'text' | 'audio' | 'both' | null;
    };
};

type SessionSummary = {
    id: number;
    subject: string | null;
    language_id: number | null;
    language: LanguageOption | null;
    turns_count: number;
    saved_examples_count: number;
    last_message_preview: string | null;
    updated_at: string | null;
};

type SessionDetail = {
    id: number;
    subject: string | null;
    language_id: number | null;
    language: LanguageOption | null;
    turns_count: number;
    saved_examples_count: number;
    turns: {
        id: number;
        language_id: number | null;
        language: LanguageOption | null;
        created_at: string | null;
        raw_transcript: string | null;
        interpreted_text: string | null;
        content: string;
        audio_path: string | null;
        speaker_type: SpeakerType | null;
        speaker_confidence: number | null;
        voice_profile_id: number | null;
        is_corrected: boolean;
        confirmation_type: ConfirmationType | null;
        transcript_confidence: number | null;
        speaker_decision_score: number | null;
        speaker_user_threshold: number | null;
        speaker_unknown_threshold: number | null;
        retrieval_examples_used: number;
        retrieval_source: 'text' | 'audio' | 'both' | null;
    }[];
};

type SaveCorrectionSuccess = {
    data: {
        message: {
            id: number;
            content: string;
            interpreted_text: string | null;
            is_corrected: boolean;
        };
        training_example: {
            message_id: number;
            confirmation_type: ConfirmationType;
        };
        assistant_message: {
            id: number;
            content: string;
        } | null;
    };
};

type DeleteTurnSuccess = {
    data: {
        deleted_message_ids: number[];
    };
};

type ApiErrorPayload = {
    message?: string;
    errors?: Record<string, string[]>;
};

type LiveTurn = {
    id: number;
    createdAt: string | null;
    rawTranscript: string;
    interpretedText: string | null;
    canonicalText: string | null;
    transcriptConfidence: number | null;
    speakerType: SpeakerType;
    speakerConfidence: number | null;
    speakerDecisionScore: number | null;
    speakerUserThreshold: number | null;
    speakerUnknownThreshold: number | null;
    confirmationType: ConfirmationType | null;
    languageId: number | null;
    retrievalExamplesUsed: number;
    retrievalSource: 'text' | 'audio' | 'both' | null;
    isCorrected: boolean;
    activeTab: 'raw' | 'understood' | 'meant';
    isEditing: boolean;
    draftCorrection: string;
    isSaving: boolean;
    isDeleting: boolean;
    saveError: string | null;
    deleteError: string | null;
};

const MIN_RECORDING_MS = 350;

const props = defineProps<{
    defaultLanguageId: number | null;
    languages: LanguageOption[];
    sessions: SessionSummary[];
    session: SessionDetail;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: 'Live Sessions',
        href: ShowLiveSessionIndexController(),
    },
    {
        title: props.session.subject?.trim() || `Live Session #${sessionId.value}`,
        href: ShowLiveSessionChatController(sessionId.value),
    },
]);

const availableLanguages = computed(() => props.languages ?? []);
const sessions = ref<SessionSummary[]>(props.sessions ?? []);
const sessionId = ref<number>(props.session.id);
const selectedLanguageId = ref<number | null>(props.session.language_id ?? props.defaultLanguageId ?? availableLanguages.value[0]?.id ?? null);
const sessionSwitcherId = ref<number>(props.session.id);
const turns = ref<LiveTurn[]>([]);
const generalError = ref<string | null>(null);
const sessionError = ref<string | null>(null);
const isRecording = ref(false);
const isPreparingRecording = ref(false);
const isSending = ref(false);
const processingStage = ref<ProcessingStage | null>(null);
const isSpacebarHeld = ref(false);
const speakingTurnId = ref<number | null>(null);
const mediaRecorder = ref<MediaRecorder | null>(null);
const mediaStream = ref<MediaStream | null>(null);
const recordingStartedAt = ref<number | null>(null);
const conversationViewport = ref<HTMLElement | null>(null);
const turnPendingDeletion = ref<LiveTurn | null>(null);
const processingStageTimers = ref<number[]>([]);

const currentSessionSummary = computed(
    () => sessions.value.find((session) => session.id === sessionId.value) ?? null,
);

const currentSessionLanguage = computed(
    () =>
        availableLanguages.value.find((language) => language.id === selectedLanguageId.value)
        ?? currentSessionSummary.value?.language
        ?? props.session.language
        ?? null,
);

const supportsRecording = computed(
    () =>
        typeof window !== 'undefined' &&
        window.isSecureContext &&
        'MediaRecorder' in window &&
        !!navigator.mediaDevices?.getUserMedia,
);
const supportsSpeechSynthesis = computed(
    () => typeof window !== 'undefined' && 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window,
);

const recordingSupportReason = computed(() => {
    if (typeof window === 'undefined') {
        return null;
    }

    if (!window.isSecureContext) {
        return 'Microphone recording requires HTTPS or localhost.';
    }

    if (!('MediaRecorder' in window) || !navigator.mediaDevices?.getUserMedia) {
        return 'This browser does not support microphone recording here.';
    }

    return null;
});

const liveStatus = computed(() => {
    if (isRecording.value) {
        return {
            label: 'Recording',
            className: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200',
        };
    }

    if (isPreparingRecording.value) {
        return {
            label: 'Preparing mic',
            className: 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-200',
        };
    }

    if (isSending.value && processingStage.value === 'speaker-detection') {
        return {
            label: 'Checking speaker',
            className: 'bg-violet-100 text-violet-800 dark:bg-violet-950/60 dark:text-violet-200',
        };
    }

    if (isSending.value && processingStage.value === 'interpretation') {
        return {
            label: 'Interpreting',
            className: 'bg-cyan-100 text-cyan-800 dark:bg-cyan-950/60 dark:text-cyan-200',
        };
    }

    if (isSending.value) {
        return {
            label: 'Transcribing',
            className: 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-200',
        };
    }

    return {
        label: 'Ready',
        className: 'bg-slate-200 text-slate-800 dark:bg-slate-900 dark:text-slate-200',
    };
});

const processingFeedback = computed(() => {
    if (isPreparingRecording.value) {
        return {
            title: 'Preparing microphone',
            description: 'Waiting for microphone access before recording starts.',
        };
    }

    if (isRecording.value) {
        return {
            title: 'Recording in progress',
            description: 'Keep holding to capture the current turn, then release to submit it.',
        };
    }

    if (processingStage.value === 'speaker-detection') {
        return {
            title: 'Checking who spoke',
            description: 'The system is verifying whether this turn belongs to you, another speaker, or is still uncertain.',
        };
    }

    if (processingStage.value === 'interpretation') {
        return {
            title: 'Interpreting user meaning',
            description: 'If this is your turn, the system is repairing the meaning conservatively and checking past examples.',
        };
    }

    if (isSending.value) {
        return {
            title: 'Transcribing audio',
            description: 'The recording is being normalized and converted into text.',
        };
    }

    return null;
});

const processingButtonLabel = computed(() => {
    if (isPreparingRecording.value) {
        return 'Arming microphone…';
    }

    if (isRecording.value) {
        return 'Release to send';
    }

    if (processingStage.value === 'speaker-detection') {
        return 'Checking speaker…';
    }

    if (processingStage.value === 'interpretation') {
        return 'Interpreting…';
    }

    if (isSending.value) {
        return 'Transcribing…';
    }

    return 'Hold to talk';
});

const showProcessingTurn = computed(() => processingFeedback.value !== null);

function parseApiError(payload: ApiErrorPayload, fallback: string): string {
    const firstValidationError = payload.errors ? Object.values(payload.errors).flat()[0] : null;

    return firstValidationError ?? payload.message ?? fallback;
}

function languageLabel(language: LanguageOption | null | undefined): string {
    if (!language) {
        return 'Unspecified';
    }

    return [language.flag_emoji, language.native_name, `(${language.code})`].filter(Boolean).join(' ');
}

function transcriptConfidenceLabel(transcriptConfidence: number | null): string {
    if (transcriptConfidence === null || Number.isNaN(transcriptConfidence)) {
        return 'Confidence unavailable';
    }

    return `${Math.round(transcriptConfidence * 100)}%`;
}

function speakerConfidenceLabel(speakerConfidence: number | null): string {
    if (speakerConfidence === null || Number.isNaN(speakerConfidence)) {
        return 'Confidence unavailable';
    }

    return `${Math.round(speakerConfidence * 100)}%`;
}

function speakerLabel(speakerType: SpeakerType): string {
    if (speakerType === 'other') {
        return 'Other';
    }

    if (speakerType === 'unknown') {
        return 'Unknown';
    }

    return 'Me';
}

function speakerBadgeClass(speakerType: SpeakerType): string {
    if (speakerType === 'other') {
        return 'bg-slate-200 text-slate-800 dark:bg-slate-900 dark:text-slate-200';
    }

    if (speakerType === 'unknown') {
        return 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200';
    }

    return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200';
}

function canCorrectTurn(turn: LiveTurn): boolean {
    return turn.speakerType === 'user';
}

function isSpeakingTurn(turn: LiveTurn): boolean {
    return speakingTurnId.value === turn.id;
}

function sessionSubjectLabel(session: SessionSummary | SessionDetail): string {
    return session.subject?.trim() || `Live Session #${session.id}`;
}

function sessionUpdatedAtLabel(updatedAt: string | null): string {
    if (!updatedAt) {
        return 'No recent activity';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(updatedAt));
}

function turnTimestampLabel(createdAt: string | null): string | null {
    if (!createdAt) {
        return null;
    }

    return new Intl.DateTimeFormat(undefined, {
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(createdAt));
}

function scrollConversationToBottom(): void {
    void nextTick(() => {
        conversationViewport.value?.scrollTo({
            top: conversationViewport.value.scrollHeight,
            behavior: 'smooth',
        });
    });
}

function clearProcessingStageTimers(): void {
    processingStageTimers.value.forEach((timer) => window.clearTimeout(timer));
    processingStageTimers.value = [];
}

function beginProcessingStageSequence(): void {
    clearProcessingStageTimers();
    processingStage.value = 'transcribing';
    processingStageTimers.value = [
        window.setTimeout(() => {
            if (isSending.value) {
                processingStage.value = 'speaker-detection';
            }
        }, 700),
        window.setTimeout(() => {
            if (isSending.value) {
                processingStage.value = 'interpretation';
            }
        }, 1500),
    ];
}

function stopProcessingStageSequence(): void {
    clearProcessingStageTimers();
    processingStage.value = null;
}

function hydrateTurn(turn: SessionDetail['turns'][number]): LiveTurn {
    return {
        id: turn.id,
        createdAt: turn.created_at,
        rawTranscript: turn.raw_transcript ?? '',
        interpretedText: turn.interpreted_text ?? null,
        canonicalText: turn.content,
        transcriptConfidence: turn.transcript_confidence ?? null,
        speakerType: (turn.speaker_type ?? 'unknown') as SpeakerType,
        speakerConfidence: turn.speaker_confidence ?? null,
        speakerDecisionScore: turn.speaker_decision_score ?? null,
        speakerUserThreshold: turn.speaker_user_threshold ?? null,
        speakerUnknownThreshold: turn.speaker_unknown_threshold ?? null,
        confirmationType: turn.confirmation_type ?? null,
        languageId: turn.language_id ?? null,
        retrievalExamplesUsed: turn.retrieval_examples_used ?? 0,
        retrievalSource: turn.retrieval_source ?? null,
        isCorrected: turn.is_corrected,
        activeTab: turn.is_corrected ? 'meant' : 'understood',
        isEditing: false,
        draftCorrection: turn.content,
        isSaving: false,
        isDeleting: false,
        saveError: null,
        deleteError: null,
    };
}

function appendTurn(payload: ChatSuccess): void {
    turns.value.push({
        id: payload.user_message.id,
        createdAt: payload.user_message.created_at,
        rawTranscript: payload.raw_transcript,
        interpretedText: payload.interpreted_text,
        canonicalText: payload.user_message.content,
        transcriptConfidence: payload.transcript_confidence,
        speakerType: payload.user_message.speaker_type ?? payload.speaker_type,
        speakerConfidence: payload.user_message.speaker_confidence ?? payload.speaker_confidence,
        speakerDecisionScore: payload.user_message.speaker_decision_score,
        speakerUserThreshold: payload.user_message.speaker_user_threshold,
        speakerUnknownThreshold: payload.user_message.speaker_unknown_threshold,
        confirmationType: payload.user_message.confirmation_type,
        languageId: payload.user_message.language_id,
        retrievalExamplesUsed: payload.user_message.retrieval_examples_used,
        retrievalSource: payload.user_message.retrieval_source,
        isCorrected: payload.user_message.is_corrected,
        activeTab: payload.user_message.is_corrected ? 'meant' : 'understood',
        isEditing: false,
        draftCorrection: payload.user_message.content,
        isSaving: false,
        isDeleting: false,
        saveError: null,
        deleteError: null,
    });

    const session = currentSessionSummary.value;

    if (session) {
        session.turns_count += 1;
        session.saved_examples_count += payload.user_message.confirmation_type ? 1 : 0;
        session.last_message_preview = payload.user_message.content;
        session.updated_at = new Date().toISOString();
        session.language_id = payload.session_language_id ?? session.language_id;
    }

    scrollConversationToBottom();
}

function stopStream(): void {
    mediaStream.value?.getTracks().forEach((track) => track.stop());
    mediaStream.value = null;
    mediaRecorder.value = null;
    isRecording.value = false;
    isPreparingRecording.value = false;
    recordingStartedAt.value = null;
}

async function submitAudioTurn(audioBlob: Blob): Promise<void> {
    isSending.value = true;
    generalError.value = null;
    beginProcessingStageSequence();
    scrollConversationToBottom();

    const formData = new FormData();
    formData.append(
        'audio',
        new File([audioBlob], `live-session-${Date.now()}.webm`, { type: audioBlob.type || 'audio/webm' }),
    );
    formData.append('session_id', String(sessionId.value));

    if (selectedLanguageId.value !== null) {
        formData.append('language_id', String(selectedLanguageId.value));
    }

    try {
        const response = await fetch(LiveSessionTurnController.url(), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: formData,
        });

        const payload = (await response.json()) as ChatSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The live session turn could not be processed.'));
        }

        appendTurn(payload as ChatSuccess);
    } catch (error) {
        generalError.value = error instanceof Error ? error.message : 'The live session turn could not be processed.';
    } finally {
        stopProcessingStageSequence();
        isSending.value = false;
    }
}

async function startRecording(): Promise<void> {
    if (!supportsRecording.value || isRecording.value || isPreparingRecording.value || isSending.value) {
        return;
    }

    try {
        generalError.value = null;
        isPreparingRecording.value = true;

        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        const chunks: Blob[] = [];
        const recorder = new MediaRecorder(stream);

        recorder.ondataavailable = (event) => {
            if (event.data.size > 0) {
                chunks.push(event.data);
            }
        };

        recorder.onstop = async () => {
            const durationMs = recordingStartedAt.value === null ? 0 : Date.now() - recordingStartedAt.value;
            stopStream();

            if (durationMs < MIN_RECORDING_MS) {
                generalError.value = 'Recording too short. Hold the button a little longer and try again.';
                return;
            }

            const audioBlob = new Blob(chunks, { type: recorder.mimeType || 'audio/webm' });

            if (!audioBlob.size) {
                generalError.value = 'No audio was captured from the microphone.';
                return;
            }

            await submitAudioTurn(audioBlob);
        };

        mediaStream.value = stream;
        mediaRecorder.value = recorder;
        recordingStartedAt.value = Date.now();
        isRecording.value = true;
        isPreparingRecording.value = false;
        recorder.start();
    } catch {
        generalError.value = 'Microphone access failed. Check browser permissions and try again.';
        stopStream();
    }
}

function stopRecording(): void {
    if (!mediaRecorder.value || !isRecording.value) {
        return;
    }

    mediaRecorder.value.stop();
}

function beginCorrection(turn: LiveTurn): void {
    if (!canCorrectTurn(turn) || turn.isSaving) {
        return;
    }

    turn.isEditing = true;
    turn.saveError = null;
    turn.activeTab = 'meant';
    turn.draftCorrection = turn.canonicalText ?? turn.interpretedText ?? turn.rawTranscript;
}

function cancelCorrection(turn: LiveTurn): void {
    if (turn.isSaving) {
        return;
    }

    turn.isEditing = false;
    turn.saveError = null;
    turn.activeTab = turn.isCorrected ? 'meant' : 'understood';
    turn.draftCorrection = turn.canonicalText ?? turn.interpretedText ?? turn.rawTranscript;
}

async function saveCorrection(turn: LiveTurn): Promise<void> {
    if (!canCorrectTurn(turn) || turn.isSaving) {
        return;
    }

    turn.isSaving = true;
    turn.saveError = null;

    try {
        const response = await fetch(TrainingExampleController.url(), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                message_id: turn.id,
                user_correction: turn.draftCorrection.trim(),
                metadata: { source: 'live-session-ui' },
            }),
        });

        const payload = (await response.json()) as SaveCorrectionSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The correction could not be saved.'));
        }

        const correctionPayload = payload as SaveCorrectionSuccess;

        turn.canonicalText = correctionPayload.data.message.content;
        turn.interpretedText = correctionPayload.data.message.interpreted_text;
        turn.isCorrected = correctionPayload.data.message.is_corrected;
        turn.confirmationType = correctionPayload.data.training_example.confirmation_type;
        turn.draftCorrection = correctionPayload.data.message.content;
        turn.isEditing = false;
        turn.activeTab = 'meant';

        const session = currentSessionSummary.value;

        if (session) {
            session.last_message_preview = correctionPayload.data.message.content;
            session.updated_at = new Date().toISOString();
        }
    } catch (error) {
        turn.saveError = error instanceof Error ? error.message : 'The correction could not be saved.';
    } finally {
        turn.isSaving = false;
    }
}

function requestDeleteTurn(turn: LiveTurn): void {
    if (turn.isDeleting) {
        return;
    }

    turn.deleteError = null;
    turnPendingDeletion.value = turn;
}

function cancelDeleteTurn(): void {
    turnPendingDeletion.value = null;
}

async function confirmDeleteTurn(): Promise<void> {
    const turn = turnPendingDeletion.value;

    if (!turn || turn.isDeleting) {
        return;
    }

    turn.isDeleting = true;
    turn.deleteError = null;

    try {
        const response = await fetch(DeleteTrainingMessageController.url(turn.id), {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as DeleteTurnSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The turn could not be deleted.'));
        }

        const turnIndex = turns.value.findIndex((candidate) => candidate.id === turn.id);

        if (turnIndex !== -1) {
            turns.value.splice(turnIndex, 1);
        }

        const session = currentSessionSummary.value;

        if (session) {
            session.turns_count = Math.max(0, session.turns_count - 1);

            if (turn.confirmationType && session.saved_examples_count > 0) {
                session.saved_examples_count -= 1;
            }

            session.last_message_preview = turns.value.at(-1)?.canonicalText ?? null;
            session.updated_at = new Date().toISOString();
        }

        turnPendingDeletion.value = null;
    } catch (error) {
        turn.deleteError = error instanceof Error ? error.message : 'The turn could not be deleted.';
    } finally {
        turn.isDeleting = false;
    }
}

function stopSpeakAloud(): void {
    if (!supportsSpeechSynthesis.value) {
        speakingTurnId.value = null;
        return;
    }

    window.speechSynthesis.cancel();
    speakingTurnId.value = null;
}

function speakAloud(turn: LiveTurn): void {
    if (!canCorrectTurn(turn)) {
        return;
    }

    if (!supportsSpeechSynthesis.value) {
        generalError.value = 'Speak aloud is not available in this browser.';
        return;
    }

    const text = getSpeakAloudText(turn);

    if (!text) {
        generalError.value = 'There is no text available to speak for this turn.';
        return;
    }

    generalError.value = null;

    if (speakingTurnId.value !== null) {
        window.speechSynthesis.cancel();
    }

    const utterance = new SpeechSynthesisUtterance(text);
    const languageCode = getSpeakAloudLanguageCode(turn, availableLanguages.value, currentSessionLanguage.value?.code ?? null);

    if (languageCode) {
        utterance.lang = languageCode;

        const voice = window.speechSynthesis
            .getVoices()
            .find((candidate) => candidate.lang === languageCode || candidate.lang.startsWith(`${languageCode}-`));

        if (voice) {
            utterance.voice = voice;
        }
    }

    speakingTurnId.value = turn.id;

    utterance.onend = () => {
        if (speakingTurnId.value === turn.id) {
            speakingTurnId.value = null;
        }
    };

    utterance.onerror = () => {
        if (speakingTurnId.value === turn.id) {
            speakingTurnId.value = null;
        }

        generalError.value = 'Speak aloud could not play this turn.';
    };

    try {
        window.speechSynthesis.speak(utterance);
    } catch {
        speakingTurnId.value = null;
        generalError.value = 'Speak aloud could not start in this browser.';
    }
}

function handleHoldStart(event: PointerEvent): void {
    event.preventDefault();
    void startRecording();
}

function handleHoldEnd(event: PointerEvent): void {
    event.preventDefault();
    stopRecording();
}

function shouldIgnoreSpacebarShortcut(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    const tagName = target.tagName.toLowerCase();

    return target.isContentEditable
        || ['input', 'textarea', 'select', 'button'].includes(tagName)
        || target.closest('[contenteditable="true"]') !== null;
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.code !== 'Space' || event.repeat || isSpacebarHeld.value || shouldIgnoreSpacebarShortcut(event.target)) {
        return;
    }

    event.preventDefault();
    isSpacebarHeld.value = true;
    void startRecording();
}

function handleKeyup(event: KeyboardEvent): void {
    if (event.code !== 'Space' || shouldIgnoreSpacebarShortcut(event.target)) {
        return;
    }

    if (!isSpacebarHeld.value) {
        return;
    }

    event.preventDefault();
    isSpacebarHeld.value = false;
    stopRecording();
}

function switchSession(): void {
    if (sessionSwitcherId.value === sessionId.value) {
        return;
    }

    router.visit(ShowLiveSessionChatController(sessionSwitcherId.value));
}

onMounted(() => {
    turns.value = props.session.turns.map(hydrateTurn);
    window.addEventListener('keydown', handleKeydown);
    window.addEventListener('keyup', handleKeyup);
    scrollConversationToBottom();
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('keyup', handleKeyup);
    stopSpeakAloud();
    stopProcessingStageSequence();
    stopStream();
});
</script>

<template>
    <Head :title="sessionSubjectLabel(props.session)" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 pb-48 sm:pb-52">
            <section class="rounded-3xl border border-border/70 bg-card/90 p-6 shadow-sm sm:p-8">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="space-y-3">
                        <div class="inline-flex items-center gap-2 rounded-full border border-border/60 bg-background/85 px-3 py-1 text-xs font-medium uppercase tracking-[0.24em] text-muted-foreground">
                            <Radio class="size-3.5" />
                            Live Session
                        </div>
                        <div class="space-y-2">
                            <h1 class="text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                                {{ sessionSubjectLabel(props.session) }}
                            </h1>
                            <p class="max-w-2xl text-sm leading-6 text-muted-foreground sm:text-base">
                                This page is scoped to one live conversation workspace. Record one turn at a time, keep user turns interpretable, and store everyone else as transcript-only context.
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-col gap-3 rounded-2xl border border-border/70 bg-background/80 p-4">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-medium text-foreground">Status</span>
                            <Badge :class="liveStatus.className">
                                {{ liveStatus.label }}
                            </Badge>
                        </div>

                        <label class="space-y-2 text-sm">
                            <span class="font-medium text-foreground">Current session</span>
                            <select
                                v-model="sessionSwitcherId"
                                class="w-full rounded-xl border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                @change="switchSession"
                            >
                                <option v-for="session in sessions" :key="session.id" :value="session.id">
                                    {{ sessionSubjectLabel(session) }}
                                </option>
                            </select>
                        </label>

                        <div class="flex items-center justify-between gap-3 text-sm text-muted-foreground">
                            <span>{{ languageLabel(currentSessionSummary?.language ?? props.session.language) }}</span>
                            <Link class="font-medium text-foreground underline-offset-4 hover:underline" :href="ShowLiveSessionIndexController()">
                                Manage sessions
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            <Alert v-if="generalError" variant="destructive">
                <AlertTitle>Live session issue</AlertTitle>
                <AlertDescription>{{ generalError }}</AlertDescription>
            </Alert>

            <Alert v-if="sessionError" variant="destructive">
                <AlertTitle>Session issue</AlertTitle>
                <AlertDescription>{{ sessionError }}</AlertDescription>
            </Alert>

            <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_22rem]">
                <Card class="border-border/70">
                    <CardHeader>
                        <CardTitle>Conversation timeline</CardTitle>
                        <CardDescription>
                            Refresh-safe live turns for {{ sessionSubjectLabel(props.session) }}.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div ref="conversationViewport" class="flex max-h-[calc(100vh-23rem)] min-h-96 flex-col gap-4 overflow-y-auto pr-1">
                            <div
                                v-if="turns.length === 0 && !showProcessingTurn"
                                class="rounded-2xl border border-dashed border-border/70 bg-muted/20 px-4 py-10 text-center text-sm text-muted-foreground"
                            >
                                No turns yet. Press and hold the talk button to start this session.
                            </div>

                            <div
                                v-if="showProcessingTurn"
                                class="rounded-2xl border border-dashed border-sky-200/80 bg-sky-50/70 p-4 shadow-xs dark:border-sky-900/70 dark:bg-sky-950/20"
                            >
                                <div class="flex items-start gap-3">
                                    <Spinner class="mt-0.5 size-5 shrink-0 text-sky-700 dark:text-sky-200" />
                                    <div class="space-y-1">
                                        <p class="text-sm font-medium text-foreground">
                                            {{ processingFeedback?.title }}
                                        </p>
                                        <p class="text-sm leading-6 text-muted-foreground">
                                            {{ processingFeedback?.description }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div v-for="turn in turns" :key="turn.id" class="rounded-2xl border border-border/70 bg-background/80 p-4 shadow-xs">
                                <UserSpeechTurnCard
                                    v-if="turn.speakerType === 'user'"
                                    :active-tab="turn.activeTab"
                                    :raw-transcript="turn.rawTranscript"
                                    :interpreted-text="turn.interpretedText"
                                    :canonical-text="turn.canonicalText ?? turn.rawTranscript"
                                    :transcript-confidence="turn.transcriptConfidence"
                                    :speaker-confidence="turn.speakerConfidence"
                                    :speaker-decision-score="turn.speakerDecisionScore"
                                    :speaker-user-threshold="turn.speakerUserThreshold"
                                    :speaker-unknown-threshold="turn.speakerUnknownThreshold"
                                    :confirmation-type="turn.confirmationType"
                                    :is-corrected="turn.isCorrected"
                                    :draft-correction="turn.draftCorrection"
                                    :is-editing="turn.isEditing"
                                    :is-saving="turn.isSaving"
                                    :save-error="turn.saveError"
                                    :show-speak-aloud="true"
                                    :is-speaking="isSpeakingTurn(turn)"
                                    :retrieval-examples-used="turn.retrievalExamplesUsed"
                                    :retrieval-source="turn.retrievalSource"
                                    :timestamp-label="turnTimestampLabel(turn.createdAt)"
                                    @update:active-tab="turn.activeTab = $event"
                                    @update:draft-correction="turn.draftCorrection = $event"
                                    @start-edit="beginCorrection(turn)"
                                    @cancel-edit="cancelCorrection(turn)"
                                    @save="saveCorrection(turn)"
                                    @speak-aloud="speakAloud(turn)"
                                >
                                    <template #header-actions>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-9 px-2 text-slate-600 hover:text-slate-950 dark:text-slate-300 dark:hover:text-white"
                                            :disabled="turn.isDeleting"
                                            aria-label="Delete turn"
                                            title="Delete turn"
                                            @click="requestDeleteTurn(turn)"
                                        >
                                            <Spinner v-if="turn.isDeleting" class="size-4" />
                                            <Trash2 v-else class="size-4" />
                                        </Button>
                                    </template>
                                </UserSpeechTurnCard>

                                <div v-else class="space-y-3">
                                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                        <div class="space-y-2">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <Badge :class="speakerBadgeClass(turn.speakerType)">
                                                    {{ speakerLabel(turn.speakerType) }}
                                                </Badge>
                                                <Badge class="bg-slate-200 text-slate-800 dark:bg-slate-900 dark:text-slate-200">
                                                    Transcript-only context
                                                </Badge>
                                                <span v-if="turn.createdAt" class="text-xs text-muted-foreground">
                                                    {{ turnTimestampLabel(turn.createdAt) }}
                                                </span>
                                            </div>
                                        </div>

                                        <div class="flex items-start gap-3">
                                            <dl class="grid gap-2 text-xs text-muted-foreground sm:min-w-56">
                                                <div class="rounded-xl border border-border/60 bg-muted/20 px-3 py-2">
                                                    <dt class="font-medium text-foreground">Transcript confidence</dt>
                                                    <dd class="mt-1">
                                                        {{ transcriptConfidenceLabel(turn.transcriptConfidence) }}
                                                    </dd>
                                                </div>
                                                <div class="rounded-xl border border-border/60 bg-muted/20 px-3 py-2">
                                                    <dt class="font-medium text-foreground">Speaker confidence</dt>
                                                    <dd class="mt-1">
                                                        {{ speakerConfidenceLabel(turn.speakerConfidence) }}
                                                    </dd>
                                                </div>
                                            </dl>

                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                class="h-9 px-2 text-slate-600 hover:text-slate-950 dark:text-slate-300 dark:hover:text-white"
                                                :disabled="turn.isDeleting"
                                                aria-label="Delete turn"
                                                title="Delete turn"
                                                @click="requestDeleteTurn(turn)"
                                            >
                                                <Spinner v-if="turn.isDeleting" class="size-4" />
                                                <Trash2 v-else class="size-4" />
                                            </Button>
                                        </div>
                                    </div>

                                    <div class="space-y-3">
                                        <p class="text-sm leading-6 text-foreground">
                                            {{ turn.rawTranscript || 'No transcript available.' }}
                                        </p>
                                        <div class="rounded-xl border border-dashed border-border/70 bg-muted/20 px-3 py-2 text-sm text-muted-foreground">
                                            This turn was not interpreted because the speaker was classified as {{ speakerLabel(turn.speakerType).toLowerCase() }}.
                                        </div>
                                        <p v-if="turn.deleteError" class="text-sm text-destructive">
                                            {{ turn.deleteError }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <div class="space-y-6">
                    <Card class="border-border/70">
                        <CardHeader>
                            <CardTitle>Active session</CardTitle>
                            <CardDescription>
                                Current route-scoped live workspace.
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-4">
                            <div class="rounded-2xl border border-border/70 bg-background/80 p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-semibold text-foreground">
                                            {{ sessionSubjectLabel(props.session) }}
                                        </p>
                                        <p class="mt-1 text-xs text-muted-foreground">
                                            {{ languageLabel(currentSessionSummary?.language ?? props.session.language) }}
                                        </p>
                                    </div>
                                    <Badge class="bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
                                        Active
                                    </Badge>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-border/70 bg-background/80 p-4">
                                <p class="text-xs font-medium uppercase tracking-[0.18em] text-muted-foreground">
                                    Session activity
                                </p>
                                <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                                    <div>
                                        <dt class="text-muted-foreground">Turns</dt>
                                        <dd class="mt-1 font-semibold text-foreground">
                                            {{ currentSessionSummary?.turns_count ?? turns.length }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-muted-foreground">Saved</dt>
                                        <dd class="mt-1 font-semibold text-foreground">
                                            {{ currentSessionSummary?.saved_examples_count ?? 0 }}
                                        </dd>
                                    </div>
                                    <div class="col-span-2">
                                        <dt class="text-muted-foreground">Updated</dt>
                                        <dd class="mt-1 font-semibold text-foreground">
                                            {{ sessionUpdatedAtLabel(currentSessionSummary?.updated_at ?? null) }}
                                        </dd>
                                    </div>
                                </dl>
                            </div>

                            <label class="space-y-2 text-sm">
                                <span class="font-medium text-foreground">Capture language</span>
                                <select
                                    v-model="selectedLanguageId"
                                    class="w-full rounded-xl border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none transition focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <option v-for="language in availableLanguages" :key="language.id" :value="language.id">
                                        {{ languageLabel(language) }}
                                    </option>
                                </select>
                                <p class="text-xs text-muted-foreground">
                                    This affects the next captured turn first, before the session default.
                                </p>
                            </label>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <section
                class="fixed inset-x-0 bottom-0 z-20 border-t border-border/70 bg-background/95 px-4 py-4 shadow-[0_-12px_40px_rgba(15,23,42,0.08)] backdrop-blur"
            >
                <div class="mx-auto flex w-full max-w-6xl flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="space-y-1">
                        <p class="text-sm font-medium text-foreground">
                            Hold to talk
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Press and hold the button or hold <kbd class="rounded border border-border/70 bg-muted px-1.5 py-0.5 text-[11px]">Space</kbd> to record one turn.
                        </p>
                        <p v-if="recordingSupportReason" class="text-xs text-destructive">
                            {{ recordingSupportReason }}
                        </p>
                    </div>

                    <Button
                        type="button"
                        size="lg"
                        class="h-14 min-w-48 gap-2 rounded-full px-6"
                        :disabled="!supportsRecording || isSending"
                        @pointerdown="handleHoldStart"
                        @pointerup="handleHoldEnd"
                        @pointerleave="handleHoldEnd"
                        @pointercancel="handleHoldEnd"
                    >
                        <Spinner v-if="isPreparingRecording || isSending" class="size-5" />
                        <Square v-else-if="isRecording" class="size-5" />
                        <Mic v-else class="size-5" />
                        <span>{{ processingButtonLabel }}</span>
                    </Button>
                </div>
            </section>

            <Dialog :open="turnPendingDeletion !== null" @update:open="(open) => !open && cancelDeleteTurn()">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete live turn</DialogTitle>
                        <DialogDescription>
                            This removes the selected message from the live session timeline. The turn cannot be restored afterward.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="space-y-3">
                        <div class="rounded-xl border border-border/70 bg-muted/20 px-3 py-3 text-sm text-muted-foreground">
                            {{ turnPendingDeletion?.rawTranscript || turnPendingDeletion?.canonicalText || 'This turn has no transcript preview.' }}
                        </div>

                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="outline" :disabled="turnPendingDeletion?.isDeleting" @click="cancelDeleteTurn">
                                Cancel
                            </Button>
                            <Button type="button" variant="destructive" :disabled="turnPendingDeletion?.isDeleting" @click="confirmDeleteTurn">
                                <Spinner v-if="turnPendingDeletion?.isDeleting" class="size-4" />
                                <span v-else>Delete turn</span>
                            </Button>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    </AppLayout>
</template>
