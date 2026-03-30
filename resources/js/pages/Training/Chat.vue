<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Mic, Square, Trash2, Type, Volume2 } from 'lucide-vue-next';
import AcceptTrainingExampleController from '@/actions/App/Http/Controllers/Api/AcceptTrainingExampleController';
import DeleteTrainingMessageController from '@/actions/App/Http/Controllers/Api/DeleteTrainingMessageController';
import DeleteTrainingSessionController from '@/actions/App/Http/Controllers/Api/DeleteTrainingSessionController';
import ShowTrainingSessionController from '@/actions/App/Http/Controllers/Api/ShowTrainingSessionController';
import TrainingChatController from '@/actions/App/Http/Controllers/Api/TrainingChatController';
import TrainingExampleController from '@/actions/App/Http/Controllers/Api/TrainingExampleController';
import UpdateTrainingSessionController from '@/actions/App/Http/Controllers/Api/UpdateTrainingSessionController';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import UserSpeechTurnCard from '@/components/conversation/UserSpeechTurnCard.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard, training } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type ConfirmationType = 'pending' | 'accepted' | 'corrected';
type SpeakerType = 'user' | 'other' | 'unknown';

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
    assistant_reply: string;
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
    assistant_message: {
        id: number;
        content: string;
    } | null;
    debug?: Record<string, unknown>;
};

type ApiErrorPayload = {
    message?: string;
    errors?: Record<string, string[]>;
};

type SaveCorrectionSuccess = {
    data: {
        message: {
            id: number;
            content: string;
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

type AcceptTrainingExampleSuccess = {
    data: {
        message_id: number;
        training_example: {
            confirmation_type: ConfirmationType;
        };
    };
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
        user_message_id: number;
        assistant_message_id: number | null;
        language_id: number | null;
        language: LanguageOption | null;
        created_at: string | null;
        raw_transcript: string | null;
        interpreted_text: string | null;
        correction: string;
        assistant_reply: string;
        audio_path: string | null;
        speaker_type: SpeakerType | null;
        speaker_confidence: number | null;
        voice_profile_id: number | null;
        is_saved: boolean;
        confirmation_type: ConfirmationType | null;
        transcript_confidence: number | null;
        speaker_decision_score: number | null;
        speaker_user_threshold: number | null;
        speaker_unknown_threshold: number | null;
        retrieval_examples_used: number;
        retrieval_source: 'text' | 'audio' | 'both' | null;
        debug: Record<string, unknown> | null;
        is_trainable: boolean;
    }[];
};

type SessionDetailSuccess = {
    data: SessionDetail;
};

type DeleteSessionSuccess = {
    data: {
        deleted_session_id: number;
    };
};

type DeleteTurnSuccess = {
    data: {
        deleted_message_ids: number[];
    };
};

type UserBubbleTab = 'raw' | 'understood' | 'meant';

type TrainingTurn = {
    id: number;
    userMessageId: number;
    assistantMessageId: number | null;
    createdAt: string | null;
    rawTranscript: string;
    interpretedText: string;
    assistantReply: string;
    correction: string;
    audioUrl: string | null;
    audioPath: string | null;
    transcriptConfidence: number | null;
    languageId: number | null;
    language: LanguageOption | null;
    speakerType: SpeakerType;
    speakerConfidence: number | null;
    speakerDecisionScore: number | null;
    speakerUserThreshold: number | null;
    speakerUnknownThreshold: number | null;
    voiceProfileId: number | null;
    retrievalExamplesUsed: number;
    retrievalSource: 'text' | 'audio' | 'both' | null;
    debug: Record<string, unknown> | null;
    activeTab: UserBubbleTab;
    isEditing: boolean;
    isSaving: boolean;
    isAccepting: boolean;
    isSaved: boolean;
    confirmationType: ConfirmationType | null;
    isDeleting: boolean;
    saveError: string | null;
    deleteError: string | null;
};

const props = defineProps<{
    defaultLanguageId: number | null;
    languages: LanguageOption[];
    session: SessionDetail;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Training', href: training() },
    { title: props.session.subject || `Session #${sessionId.value}`, href: training() },
]);

const availableLanguages = computed(() => props.languages ?? []);
const turns = reactive<TrainingTurn[]>([]);
const typedFallback = ref('');
const sessionId = ref<number>(props.session.id);
const sessionSubject = ref(props.session.subject ?? '');
const sessionLanguageId = ref<number | null>(props.session.language_id ?? props.defaultLanguageId ?? availableLanguages.value[0]?.id ?? null);
const generalError = ref<string | null>(null);
const typedFallbackError = ref<string | null>(null);
const sessionError = ref<string | null>(null);
const isRecording = ref(false);
const isPreparingRecording = ref(false);
const isSending = ref(false);
const isUpdatingSession = ref(false);
const isDeletingSession = ref(false);
const turnPendingDeletion = ref<TrainingTurn | null>(null);
const isSessionDeleteDialogOpen = ref(false);
const mediaRecorder = ref<MediaRecorder | null>(null);
const mediaStream = ref<MediaStream | null>(null);
const savedExamplesCount = ref(props.session.saved_examples_count);
const audioFileInput = ref<HTMLInputElement | null>(null);
const isSpacebarHeld = ref(false);
const stopRecordingWhenReady = ref(false);
const conversationViewport = ref<HTMLElement | null>(null);

const supportsRecording = computed(
    () =>
        typeof window !== 'undefined' &&
        window.isSecureContext &&
        'MediaRecorder' in window &&
        !!navigator.mediaDevices?.getUserMedia,
);
const recordingSupportReason = computed(() => {
    if (typeof window === 'undefined') {
        return null;
    }

    if (!window.isSecureContext) {
        return 'Microphone recording requires a secure origin. Open this page over HTTPS or use localhost.';
    }

    if (!('MediaRecorder' in window) || !navigator.mediaDevices?.getUserMedia) {
        return 'This browser does not expose the recording APIs needed for microphone capture.';
    }

    return null;
});
const supportsSpeechSynthesis = computed(
    () => typeof window !== 'undefined' && 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window,
);
const sessionSummary = computed(() => [
    { label: 'Turns', value: String(turns.length) },
    { label: 'Saved', value: String(savedExamplesCount.value) },
    { label: 'Mode', value: isRecording.value ? 'Recording' : isPreparingRecording.value ? 'Arming' : isSending.value || isUpdatingSession.value ? 'Processing' : 'Ready' },
]);

function parseApiError(payload: ApiErrorPayload, fallback: string): string {
    const firstValidationError = payload.errors ? Object.values(payload.errors).flat()[0] : null;

    return firstValidationError ?? payload.message ?? fallback;
}

function scrollConversationToBottom(): void {
    void nextTick(() => {
        conversationViewport.value?.scrollTo({
            top: conversationViewport.value.scrollHeight,
            behavior: 'smooth',
        });
    });
}

function speakAssistantReply(reply: string): void {
    if (!supportsSpeechSynthesis.value || !reply.trim()) {
        return;
    }

    window.speechSynthesis.cancel();

    const utterance = new SpeechSynthesisUtterance(reply.trim());
    utterance.rate = 1;
    utterance.pitch = 1;

    window.speechSynthesis.speak(utterance);
}

function revokeTurnAudioUrls(): void {
    turns.forEach((turn) => {
        if (turn.audioUrl) {
            URL.revokeObjectURL(turn.audioUrl);
        }
    });
}

function replaceTurns(nextTurns: TrainingTurn[]): void {
    revokeTurnAudioUrls();
    turns.splice(0, turns.length, ...nextTurns);
}

function speakerLabel(speakerType: SpeakerType | null): string {
    if (speakerType === 'other') {
        return 'Other';
    }

    if (speakerType === 'unknown') {
        return 'Unknown';
    }

    return 'Me';
}

function speakerBadgeClass(speakerType: SpeakerType | null): string {
    if (speakerType === 'other') {
        return 'bg-slate-200 text-slate-800 dark:bg-slate-900 dark:text-slate-200';
    }

    if (speakerType === 'unknown') {
        return 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200';
    }

    return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200';
}

function transcriptConfidenceLabel(transcriptConfidence: number | null): string {
    if (transcriptConfidence === null || Number.isNaN(transcriptConfidence)) {
        return 'Confidence unavailable';
    }

    return `${Math.round(transcriptConfidence * 100)}% confidence`;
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

function languageLabel(language: LanguageOption | null | undefined): string {
    if (!language) {
        return 'Unspecified';
    }

    return [language.flag_emoji, language.native_name, `(${language.code})`].filter(Boolean).join(' ');
}

function buildTrainingTurns(session: SessionDetail): TrainingTurn[] {
    return session.turns.map((turn) => ({
        id: turn.id,
        userMessageId: turn.user_message_id,
        assistantMessageId: turn.assistant_message_id,
        createdAt: turn.created_at,
        rawTranscript: turn.raw_transcript ?? '',
        interpretedText: turn.interpreted_text ?? '',
        assistantReply: turn.assistant_reply,
        correction: turn.correction,
        audioUrl: null,
        audioPath: turn.audio_path,
        transcriptConfidence: turn.transcript_confidence,
        languageId: turn.language_id,
        language: turn.language,
        speakerType: turn.speaker_type ?? 'unknown',
        speakerConfidence: turn.speaker_confidence,
        speakerDecisionScore: turn.speaker_decision_score,
        speakerUserThreshold: turn.speaker_user_threshold,
        speakerUnknownThreshold: turn.speaker_unknown_threshold,
        voiceProfileId: turn.voice_profile_id,
        retrievalExamplesUsed: turn.retrieval_examples_used,
        retrievalSource: turn.retrieval_source,
        debug: turn.debug,
        activeTab: turn.is_trainable ? (turn.confirmation_type === 'corrected' ? 'meant' : 'understood') : 'raw',
        isEditing: false,
        isSaving: false,
        isAccepting: false,
        isSaved: turn.is_saved,
        confirmationType: turn.confirmation_type,
        isDeleting: false,
        saveError: null,
        deleteError: null,
    }));
}

function applySessionDetail(session: SessionDetail): void {
    sessionId.value = session.id;
    sessionSubject.value = session.subject ?? '';
    sessionLanguageId.value = session.language_id ?? props.defaultLanguageId ?? availableLanguages.value[0]?.id ?? null;
    savedExamplesCount.value = session.saved_examples_count;
    replaceTurns(buildTrainingTurns(session));
}

async function loadSession(): Promise<void> {
    sessionError.value = null;
    generalError.value = null;

    try {
        const response = await fetch(ShowTrainingSessionController.url(sessionId.value), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as SessionDetailSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The session could not be loaded.'));
        }

        applySessionDetail((payload as SessionDetailSuccess).data);
        scrollConversationToBottom();
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The session could not be loaded.';
    }
}

function stopStream(): void {
    mediaStream.value?.getTracks().forEach((track) => track.stop());
    mediaStream.value = null;
    mediaRecorder.value = null;
    isRecording.value = false;
    isPreparingRecording.value = false;
}

async function startRecording(): Promise<void> {
    if (!supportsRecording.value || isRecording.value || isSending.value || isPreparingRecording.value) {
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
            stopStream();

            const audioBlob = new Blob(chunks, { type: recorder.mimeType || 'audio/webm' });

            if (!audioBlob.size) {
                generalError.value = 'No audio was captured from the microphone.';
                return;
            }

            const audioUrl = URL.createObjectURL(audioBlob);

            await submitAudioTurn(audioBlob, audioUrl);
        };

        mediaStream.value = stream;
        mediaRecorder.value = recorder;
        isRecording.value = true;
        isPreparingRecording.value = false;
        recorder.start();

        if (stopRecordingWhenReady.value) {
            stopRecordingWhenReady.value = false;
            stopRecording();
        }
    } catch {
        generalError.value = 'Microphone access failed. Check browser permissions and try again.';
        isPreparingRecording.value = false;
        stopRecordingWhenReady.value = false;
        stopStream();
    }
}

function stopRecording(): void {
    if (!mediaRecorder.value || !isRecording.value) {
        return;
    }

    mediaRecorder.value.stop();
}

function discardRecording(): void {
    if (mediaRecorder.value) {
        mediaRecorder.value.ondataavailable = null;
        mediaRecorder.value.onstop = null;

        if (mediaRecorder.value.state !== 'inactive') {
            mediaRecorder.value.stop();
        }
    }

    stopStream();
}

function isSpacebarEvent(event: KeyboardEvent): boolean {
    return event.code === 'Space' || event.key === ' ' || event.key === 'Spacebar';
}

function shouldIgnoreRecordingShortcut(event: KeyboardEvent): boolean {
    if (event.altKey || event.ctrlKey || event.metaKey) {
        return true;
    }

    const target = event.target;

    if (!(target instanceof HTMLElement)) {
        return false;
    }

    if (target.isContentEditable) {
        return true;
    }

    return ['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON'].includes(target.tagName);
}

function handleWindowKeydown(event: KeyboardEvent): void {
    if (!isSpacebarEvent(event) || shouldIgnoreRecordingShortcut(event) || isSpacebarHeld.value) {
        return;
    }

    if (!supportsRecording.value || isSending.value) {
        return;
    }

    isSpacebarHeld.value = true;
    stopRecordingWhenReady.value = false;
    event.preventDefault();

    void startRecording();
}

function handleWindowKeyup(event: KeyboardEvent): void {
    if (!isSpacebarEvent(event) || !isSpacebarHeld.value) {
        return;
    }

    isSpacebarHeld.value = false;
    event.preventDefault();

    if (isRecording.value) {
        stopRecording();
        return;
    }

    if (isPreparingRecording.value) {
        stopRecordingWhenReady.value = true;
    }
}

async function submitAudioTurn(audioBlob: Blob | File, audioUrl: string): Promise<void> {
    isSending.value = true;
    generalError.value = null;

    const formData = new FormData();

    formData.append(
        'audio',
        audioBlob instanceof File ? audioBlob : new File([audioBlob], `training-${Date.now()}.webm`, { type: audioBlob.type || 'audio/webm' }),
    );
    formData.append('session_id', String(sessionId.value));

    if (sessionSubject.value.trim()) {
        formData.append('subject', sessionSubject.value.trim());
    }

    if (sessionLanguageId.value !== null) {
        formData.append('language_id', String(sessionLanguageId.value));
    }

    try {
        const response = await fetch(TrainingChatController.url(), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: formData,
        });

        const payload = (await response.json()) as ChatSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The training request failed.'));
        }

        pushTurn(payload as ChatSuccess, audioUrl);
    } catch (error) {
        URL.revokeObjectURL(audioUrl);
        generalError.value = error instanceof Error ? error.message : 'The training request failed.';
    } finally {
        isSending.value = false;
    }
}

async function submitTypedTurn(message: string): Promise<void> {
    isSending.value = true;
    generalError.value = null;

    try {
        const response = await fetch(TrainingChatController.url(), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                typed_message: message,
                session_id: sessionId.value,
                subject: sessionSubject.value.trim() || null,
                language_id: sessionLanguageId.value,
            }),
        });

        const payload = (await response.json()) as ChatSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The training request failed.'));
        }

        pushTurn(payload as ChatSuccess, null);
        typedFallback.value = '';
    } catch (error) {
        generalError.value = error instanceof Error ? error.message : 'The training request failed.';
    } finally {
        isSending.value = false;
    }
}

async function sendTypedFallback(): Promise<void> {
    const message = typedFallback.value.trim();

    if (!message || isSending.value) {
        typedFallbackError.value = 'Type a fallback message if you are not sending audio.';
        return;
    }

    typedFallbackError.value = null;
    await submitTypedTurn(message);
}

function pushTurn(turn: ChatSuccess, audioUrl: string | null): void {
    sessionId.value = turn.session_id;
    sessionSubject.value = sessionSubject.value.trim();
    sessionLanguageId.value = turn.session_language_id ?? sessionLanguageId.value;

    if (turn.user_message.confirmation_type !== null) {
        savedExamplesCount.value += 1;
    }

    turns.push({
        id: turn.user_message.id,
        userMessageId: turn.user_message.id,
        assistantMessageId: turn.assistant_message?.id ?? null,
        createdAt: turn.user_message.created_at,
        rawTranscript: turn.raw_transcript,
        interpretedText: turn.interpreted_text ?? '',
        assistantReply: turn.assistant_reply,
        correction: turn.user_message.content,
        audioUrl,
        audioPath: turn.audio_path,
        transcriptConfidence: turn.user_message.transcript_confidence,
        languageId: turn.user_message.language_id,
        language: availableLanguages.value.find((language) => language.id === turn.user_message.language_id) ?? null,
        speakerType: turn.user_message.speaker_type ?? turn.speaker_type,
        speakerConfidence: turn.user_message.speaker_confidence ?? turn.speaker_confidence,
        speakerDecisionScore: turn.user_message.speaker_decision_score,
        speakerUserThreshold: turn.user_message.speaker_user_threshold,
        speakerUnknownThreshold: turn.user_message.speaker_unknown_threshold,
        voiceProfileId: null,
        retrievalExamplesUsed: turn.user_message.retrieval_examples_used,
        retrievalSource: turn.user_message.retrieval_source,
        debug: turn.debug ?? null,
        activeTab: (turn.user_message.speaker_type ?? turn.speaker_type) === 'user' ? 'understood' : 'raw',
        isEditing: false,
        isSaving: false,
        isAccepting: false,
        isSaved: turn.user_message.confirmation_type !== null,
        confirmationType: turn.user_message.confirmation_type,
        isDeleting: false,
        saveError: null,
        deleteError: null,
    });

    speakAssistantReply(turn.assistant_reply);
    scrollConversationToBottom();
}

async function acceptTurn(turn: TrainingTurn): Promise<void> {
    if (turn.isAccepting || turn.confirmationType !== 'pending' || turn.speakerType !== 'user') {
        return;
    }

    turn.isAccepting = true;
    turn.saveError = null;

    try {
        const response = await fetch(AcceptTrainingExampleController.url(turn.userMessageId), {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as AcceptTrainingExampleSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The training example could not be accepted.'));
        }

        turn.confirmationType = (payload as AcceptTrainingExampleSuccess).data.training_example.confirmation_type;
        turn.isSaved = true;
    } catch (error) {
        turn.saveError = error instanceof Error ? error.message : 'The training example could not be accepted.';
    } finally {
        turn.isAccepting = false;
    }
}

async function handleAudioFileSelection(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file || isSending.value) {
        return;
    }

    generalError.value = null;
    typedFallbackError.value = null;

    const audioUrl = URL.createObjectURL(file);

    await submitAudioTurn(file, audioUrl);

    input.value = '';
}

async function saveCorrection(turn: TrainingTurn): Promise<void> {
    if (turn.isSaving) {
        return;
    }

    const wasSaved = turn.isSaved;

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
                message_id: turn.userMessageId,
                user_correction: turn.correction.trim(),
                metadata: { source: 'training-chat-ui' },
            }),
        });

        const payload = (await response.json()) as SaveCorrectionSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The correction could not be saved.'));
        }

        const assistantMessage = (payload as SaveCorrectionSuccess).data.assistant_message;

        turn.correction = turn.correction.trim();
        turn.assistantReply = assistantMessage?.content ?? turn.assistantReply;
        turn.assistantMessageId = assistantMessage?.id ?? turn.assistantMessageId;
        turn.confirmationType = (payload as SaveCorrectionSuccess).data.training_example.confirmation_type;
        turn.isSaved = true;
        turn.activeTab = 'meant';
        turn.isEditing = false;

        if (!wasSaved) {
            savedExamplesCount.value += 1;
        }

        if (assistantMessage?.content) {
            speakAssistantReply(assistantMessage.content);
        }
    } catch (error) {
        turn.saveError = error instanceof Error ? error.message : 'The correction could not be saved.';
    } finally {
        turn.isSaving = false;
    }
}

function requestDeleteTurn(turn: TrainingTurn): void {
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

    if (turn.isDeleting) {
        return;
    }

    turn.isDeleting = true;
    turn.deleteError = null;

    try {
        const response = await fetch(DeleteTrainingMessageController.url(turn.userMessageId), {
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

        if (turn.audioUrl) {
            URL.revokeObjectURL(turn.audioUrl);
        }

        const turnIndex = turns.findIndex((candidate) => candidate.id === turn.id);

        if (turnIndex !== -1) {
            turns.splice(turnIndex, 1);
        }

        if (turn.isSaved && savedExamplesCount.value > 0) {
            savedExamplesCount.value -= 1;
        }

        turnPendingDeletion.value = null;
    } catch (error) {
        turn.deleteError = error instanceof Error ? error.message : 'The turn could not be deleted.';
    } finally {
        turn.isDeleting = false;
    }
}

async function updateSession(): Promise<void> {
    if (isUpdatingSession.value) {
        return;
    }

    isUpdatingSession.value = true;
    sessionError.value = null;

    try {
        const response = await fetch(UpdateTrainingSessionController.url(sessionId.value), {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                subject: sessionSubject.value.trim() || null,
                language_id: sessionLanguageId.value,
            }),
        });

        const payload = (await response.json()) as SessionDetailSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The session could not be updated.'));
        }

        applySessionDetail((payload as SessionDetailSuccess).data);
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The session could not be updated.';
    } finally {
        isUpdatingSession.value = false;
    }
}

function requestDeleteSession(): void {
    if (isDeletingSession.value) {
        return;
    }

    isSessionDeleteDialogOpen.value = true;
}

function cancelDeleteSession(): void {
    isSessionDeleteDialogOpen.value = false;
}

async function confirmDeleteSession(): Promise<void> {
    if (isDeletingSession.value) {
        return;
    }

    isDeletingSession.value = true;
    sessionError.value = null;

    try {
        const response = await fetch(DeleteTrainingSessionController.url(sessionId.value), {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as DeleteSessionSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The session could not be deleted.'));
        }

        isSessionDeleteDialogOpen.value = false;
        router.visit(training());
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The session could not be deleted.';
    } finally {
        isDeletingSession.value = false;
    }
}

onMounted(() => {
    applySessionDetail(props.session);
    window.addEventListener('keydown', handleWindowKeydown);
    window.addEventListener('keyup', handleWindowKeyup);
    scrollConversationToBottom();
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleWindowKeydown);
    window.removeEventListener('keyup', handleWindowKeyup);
    isSpacebarHeld.value = false;
    stopRecordingWhenReady.value = false;
    if (supportsSpeechSynthesis.value) {
        window.speechSynthesis.cancel();
    }
    revokeTurnAudioUrls();
    discardRecording();
});
</script>

<template>
    <Head :title="sessionSubject || `Training Session #${sessionId}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4">
            <section class="rounded-[2rem] border border-border/70 bg-[linear-gradient(135deg,rgba(7,89,133,0.96),rgba(14,116,144,0.9),rgba(245,158,11,0.34))] px-6 py-8 text-white shadow-sm">
                <div class="grid gap-6 lg:grid-cols-[1.5fr_0.9fr]">
                    <div class="space-y-4">
                        <Badge class="bg-white/14 text-white hover:bg-white/14">Training Chat</Badge>
                        <h1 class="max-w-3xl text-3xl font-semibold tracking-tight sm:text-4xl">
                            Work one session at a time without the enrollment and session list clutter.
                        </h1>
                        <p class="max-w-2xl text-sm leading-7 text-white/82 sm:text-base">
                            This page keeps the conversation flow, corrections, and trusted-memory controls focused on a single training session.
                        </p>
                    </div>

                    <Card class="border-white/15 bg-white/10 text-white shadow-none">
                        <CardHeader><CardTitle>Session</CardTitle></CardHeader>
                        <CardContent class="space-y-4">
                            <div class="grid grid-cols-3 gap-3">
                                <div v-for="item in sessionSummary" :key="item.label" class="rounded-2xl border border-white/12 bg-black/12 px-4 py-3">
                                    <p class="text-xs uppercase tracking-[0.2em] text-white/60">{{ item.label }}</p>
                                    <p class="mt-2 text-2xl font-semibold">{{ item.value }}</p>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-white/12 bg-black/12 px-4 py-4">
                                <div class="grid gap-2">
                                    <Label for="session-subject" class="text-white">Session subject</Label>
                                    <Input
                                        id="session-subject"
                                        v-model="sessionSubject"
                                        type="text"
                                        class="border-white/20 bg-white/10 text-white placeholder:text-white/40"
                                        placeholder="Laravel, Marvel, daily life, Laracon..."
                                    />
                                    <InputError :message="sessionError ?? undefined" />
                                </div>

                                <div class="mt-4 grid gap-2">
                                    <Label for="session-language" class="text-white">Session language</Label>
                                    <select
                                        id="session-language"
                                        v-model="sessionLanguageId"
                                        class="h-10 rounded-xl border border-white/20 bg-white/10 px-3 text-sm text-white outline-none transition focus-visible:border-white/40"
                                    >
                                        <option :value="null" class="text-slate-950">Use default</option>
                                        <option v-for="language in availableLanguages" :key="language.id" :value="language.id" class="text-slate-950">
                                            {{ languageLabel(language) }}
                                        </option>
                                    </select>
                                </div>

                                <div class="mt-4 flex flex-wrap gap-3">
                                    <Button type="button" variant="secondary" class="bg-white text-slate-950 hover:bg-white/90" :disabled="isUpdatingSession" @click="updateSession">
                                        <Spinner v-if="isUpdatingSession" />
                                        <span v-else>Update session</span>
                                    </Button>
                                    <Button type="button" variant="secondary" class="bg-white/12 text-white hover:bg-white/18" @click="loadSession">
                                        Refresh turns
                                    </Button>
                                    <Button type="button" variant="destructive" :disabled="isDeletingSession" @click="requestDeleteSession">
                                        <Spinner v-if="isDeletingSession" />
                                        <span v-else>Delete session</span>
                                    </Button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </section>

            <Alert v-if="generalError" variant="destructive">
                <AlertTitle>Request failed</AlertTitle>
                <AlertDescription>{{ generalError }}</AlertDescription>
            </Alert>

            <Card class="border-border/70">
                <CardHeader>
                    <CardTitle>Conversation</CardTitle>
                    <CardDescription>
                        The session reads like a normal chat, while each user message still exposes the raw transcript, interpreted meaning, and overwrite state.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div v-if="turns.length === 0" class="rounded-2xl border border-dashed border-border/80 bg-muted/30 p-6 text-sm leading-6 text-muted-foreground">
                        Record a spoken turn or use the typed fallback. The backend will preserve the audio, transcribe it through Laravel AI, infer the intended meaning, and respond conversationally.
                    </div>

                    <div v-else ref="conversationViewport" class="space-y-6 rounded-[2rem] border border-border/70 bg-muted/15 p-4 sm:p-6">
                        <div v-for="turn in turns" :key="turn.id" class="space-y-3">
                            <div class="flex justify-end">
                                <UserSpeechTurnCard
                                    v-if="turn.speakerType === 'user'"
                                    class="max-w-3xl border-cyan-200/80 bg-cyan-50/90 text-slate-950 dark:border-cyan-950/80 dark:bg-cyan-950/35 dark:text-white"
                                    :active-tab="turn.activeTab"
                                    :raw-transcript="turn.rawTranscript"
                                    :interpreted-text="turn.interpretedText"
                                    :canonical-text="turn.correction"
                                    :transcript-confidence="turn.transcriptConfidence"
                                    :speaker-confidence="turn.speakerConfidence"
                                    :speaker-decision-score="turn.speakerDecisionScore"
                                    :speaker-user-threshold="turn.speakerUserThreshold"
                                    :speaker-unknown-threshold="turn.speakerUnknownThreshold"
                                    :confirmation-type="turn.confirmationType"
                                    :is-corrected="turn.confirmationType === 'corrected'"
                                    :draft-correction="turn.correction"
                                    :is-editing="turn.isEditing"
                                    :is-saving="turn.isSaving"
                                    :is-accepting="turn.isAccepting"
                                    :save-error="turn.saveError"
                                    :show-accept-action="turn.confirmationType === 'pending'"
                                    :retrieval-examples-used="turn.retrievalExamplesUsed"
                                    :retrieval-source="turn.retrievalSource"
                                    :timestamp-label="turnTimestampLabel(turn.createdAt)"
                                    :audio-url="turn.audioUrl"
                                    @update:active-tab="turn.activeTab = $event"
                                    @update:draft-correction="turn.correction = $event"
                                    @start-edit="() => { turn.activeTab = 'meant'; turn.isEditing = true; }"
                                    @cancel-edit="() => { turn.isEditing = false; turn.activeTab = turn.confirmationType === 'corrected' ? 'meant' : 'understood'; }"
                                    @save="saveCorrection(turn)"
                                    @accept="acceptTurn(turn)"
                                >
                                    <template #header-actions>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-8 px-2 text-slate-600 hover:text-slate-950 dark:text-slate-300 dark:hover:text-white"
                                            :disabled="turn.isDeleting"
                                            aria-label="Delete turn"
                                            title="Delete turn"
                                            @click="requestDeleteTurn(turn)"
                                        >
                                            <Spinner v-if="turn.isDeleting" />
                                            <Trash2 v-else class="size-4" />
                                        </Button>
                                    </template>
                                </UserSpeechTurnCard>

                                <article v-else class="w-full max-w-3xl rounded-[2rem] border border-cyan-200/80 bg-cyan-50/90 p-4 text-slate-950 shadow-sm dark:border-cyan-950/80 dark:bg-cyan-950/35 dark:text-white">
                                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-cyan-300/70 pb-3 dark:border-cyan-900/80">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <Badge :class="speakerBadgeClass(turn.speakerType)">
                                                {{ speakerLabel(turn.speakerType) }}
                                            </Badge>
                                            <span v-if="turn.createdAt" class="text-xs text-slate-600 dark:text-slate-300">
                                                {{ turnTimestampLabel(turn.createdAt) }}
                                            </span>
                                        </div>

                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="h-8 px-2 text-slate-600 hover:text-slate-950 dark:text-slate-300 dark:hover:text-white"
                                            :disabled="turn.isDeleting"
                                            aria-label="Delete turn"
                                            title="Delete turn"
                                            @click="requestDeleteTurn(turn)"
                                        >
                                            <Spinner v-if="turn.isDeleting" />
                                            <Trash2 v-else class="size-4" />
                                        </Button>
                                    </div>

                                    <div class="mt-4 space-y-4">
                                        <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-600 dark:text-slate-300">
                                            Transcript confidence: {{ transcriptConfidenceLabel(turn.transcriptConfidence) }}
                                        </p>
                                        <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-600 dark:text-slate-300">
                                            Speaker: {{ speakerLabel(turn.speakerType) }}<span v-if="turn.speakerConfidence !== null"> · {{ Math.round(turn.speakerConfidence * 100) }}% match</span>
                                        </p>
                                        <p class="text-sm leading-7">{{ turn.rawTranscript }}</p>
                                        <p class="text-xs leading-6 text-slate-600 dark:text-slate-300">
                                            This turn was stored as conversation context only. Interpretation, correction, and training memory were skipped because the speaker was classified as {{ speakerLabel(turn.speakerType).toLowerCase() }}.
                                        </p>

                                        <div v-if="turn.audioUrl" class="rounded-2xl border border-cyan-200/80 bg-white/80 p-3 dark:border-cyan-900/80 dark:bg-slate-950/40">
                                            <div class="mb-2 flex items-center gap-2 text-xs font-medium uppercase tracking-[0.18em] text-muted-foreground">
                                                <Volume2 class="size-4" /> Playback
                                            </div>
                                            <audio controls :src="turn.audioUrl" class="w-full" />
                                        </div>

                                        <InputError :message="turn.deleteError ?? undefined" />
                                    </div>
                                </article>
                            </div>

                            <div v-if="turn.assistantReply" class="flex justify-start">
                                <article class="w-full max-w-3xl rounded-[2rem] border border-border/70 bg-background p-4 shadow-xs">
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-muted-foreground">Assistant reply</p>
                                    <p class="mt-3 text-sm leading-7">{{ turn.assistantReply }}</p>
                                </article>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card class="border-border/70">
                <CardHeader>
                    <CardTitle>Speak a turn</CardTitle>
                    <CardDescription>
                        Recording is the primary path. Stop recording and the page uploads the raw audio immediately.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-5">
                    <div class="grid gap-4 lg:grid-cols-[1.2fr_0.8fr]">
                        <div class="rounded-3xl border border-border/70 bg-muted/30 p-5">
                            <input
                                ref="audioFileInput"
                                type="file"
                                accept="audio/*,.wav,.mp3,.m4a,.webm,.ogg"
                                class="hidden"
                                @change="handleAudioFileSelection"
                            >
                            <div class="flex flex-wrap gap-3">
                                <Button
                                    type="button"
                                    class="h-12 min-w-36"
                                    :disabled="!supportsRecording || isRecording || isPreparingRecording || isSending"
                                    @click="startRecording"
                                >
                                    <Mic class="mr-2 size-4" /> Record
                                </Button>
                                <Button type="button" variant="secondary" class="h-12 min-w-36" :disabled="!isRecording" @click="stopRecording">
                                    <Square class="mr-2 size-4" /> Stop
                                </Button>
                                <Button type="button" variant="secondary" class="h-12 min-w-36" :disabled="isSending" @click="audioFileInput?.click()">
                                    Upload audio
                                </Button>
                                <span class="self-center text-sm text-muted-foreground">
                                    {{ isRecording ? 'Listening… release Space to stop.' : isPreparingRecording ? 'Starting microphone…' : isSending ? 'Uploading…' : 'Ready. Hold Space to record.' }}
                                </span>
                            </div>
                            <p v-if="recordingSupportReason" class="mt-4 text-sm leading-6 text-amber-600 dark:text-amber-400">
                                {{ recordingSupportReason }}
                            </p>
                            <p v-else class="mt-4 text-sm leading-6 text-muted-foreground">
                                Raw audio is uploaded first. The backend then uses Laravel AI for transcription before interpretation starts.
                            </p>
                        </div>

                        <div class="rounded-3xl border border-border/70 bg-background p-5">
                            <div class="flex items-center gap-2 text-sm font-medium">
                                <Type class="size-4 text-muted-foreground" /> Typed fallback
                            </div>
                            <div class="mt-3 grid gap-2">
                                <Label for="typed-fallback">Message</Label>
                                <Input id="typed-fallback" v-model="typedFallback" type="text" placeholder="Use this only when audio is unavailable" />
                                <InputError :message="typedFallbackError ?? undefined" />
                            </div>
                            <Button type="button" variant="secondary" class="mt-4 w-full" :disabled="isSending" @click="sendTypedFallback">
                                <Spinner v-if="isSending && !isRecording" />
                                Send typed fallback
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Dialog :open="turnPendingDeletion !== null" @update:open="(open) => !open && cancelDeleteTurn()">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete turn</DialogTitle>
                        <DialogDescription>
                            This removes the selected user turn and any paired assistant reply from the training session.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="space-y-3">
                        <div class="rounded-xl border border-border/70 bg-muted/20 px-3 py-3 text-sm text-muted-foreground">
                            {{ turnPendingDeletion?.rawTranscript || turnPendingDeletion?.correction || 'Selected training turn' }}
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

            <Dialog :open="isSessionDeleteDialogOpen" @update:open="(open) => !open && cancelDeleteSession()">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete training session</DialogTitle>
                        <DialogDescription>
                            This removes the session and all of its recorded turns. The action cannot be undone.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="space-y-3">
                        <div class="rounded-xl border border-border/70 bg-muted/20 px-3 py-3 text-sm text-muted-foreground">
                            {{ sessionSubject || `Training Session #${sessionId}` }}
                        </div>

                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="outline" :disabled="isDeletingSession" @click="cancelDeleteSession">
                                Cancel
                            </Button>
                            <Button type="button" variant="destructive" :disabled="isDeletingSession" @click="confirmDeleteSession">
                                <Spinner v-if="isDeletingSession" class="size-4" />
                                <span v-else>Delete session</span>
                            </Button>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    </AppLayout>
</template>
