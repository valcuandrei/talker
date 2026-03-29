<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Mic, Square, Trash2, Type, Volume2 } from 'lucide-vue-next';
import TrainingChatController from '@/actions/App/Http/Controllers/Api/TrainingChatController';
import TrainingExampleController from '@/actions/App/Http/Controllers/Api/TrainingExampleController';
import TrainingSessionController from '@/actions/App/Http/Controllers/Api/TrainingSessionController';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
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
        content: string;
        language_id: number | null;
        is_corrected: boolean;
        confirmation_type: ConfirmationType | null;
        transcript_confidence: number | null;
        speaker_type: SpeakerType | null;
        speaker_confidence: number | null;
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

type CreateSessionSuccess = {
    data: {
        id: number;
        language_id: number | null;
        mode: string;
        subject: string | null;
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

type SessionListSuccess = {
    data: SessionSummary[];
};

type SessionDetailSuccess = {
    data: {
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
            debug: Record<string, unknown> | null;
            is_trainable: boolean;
        }[];
    };
};

type VoiceEnrollmentProfile = {
    id: number;
    name: string | null;
    is_active: boolean;
    sample_count: number;
    has_embedding: boolean;
    samples: {
        id: number;
        audio_path: string;
        duration_ms: number | null;
        created_at: string | null;
    }[];
};

type VoiceEnrollmentStatusSuccess = {
    data: {
        sample_target_count: number;
        active_profile: VoiceEnrollmentProfile | null;
        draft_profile: VoiceEnrollmentProfile | null;
    };
};

type VoiceEnrollmentSampleSuccess = {
    data: VoiceEnrollmentProfile;
};

type VoiceEnrollmentDeleteSuccess = {
    data: {
        deleted_voice_sample_id: number;
        profile: VoiceEnrollmentProfile;
    };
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

type UserBubbleTab = 'raw' | 'understood' | 'overwrite';

type TrainingTurn = {
    id: number;
    userMessageId: number;
    assistantMessageId: number | null;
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
    voiceProfileId: number | null;
    debug: Record<string, unknown> | null;
    activeTab: UserBubbleTab;
    isSaving: boolean;
    isAccepting: boolean;
    isSaved: boolean;
    confirmationType: ConfirmationType | null;
    isDeleting: boolean;
    saveError: string | null;
    deleteError: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Training Mode', href: training() },
];

const page = usePage<{ languages: LanguageOption[]; defaultLanguageId: number | null }>();
const availableLanguages = computed(() => page.props.languages ?? []);
const initialLanguageId = computed(() => page.props.defaultLanguageId ?? availableLanguages.value[0]?.id ?? null);

const turns = reactive<TrainingTurn[]>([]);
const typedFallback = ref('');
const sessionId = ref<number | null>(null);
const sessionSubject = ref('');
const sessionLanguageId = ref<number | null>(initialLanguageId.value);
const generalError = ref<string | null>(null);
const typedFallbackError = ref<string | null>(null);
const sessionError = ref<string | null>(null);
const sessionsError = ref<string | null>(null);
const isRecording = ref(false);
const isPreparingRecording = ref(false);
const isSending = ref(false);
const isCreatingSession = ref(false);
const isLoadingSessions = ref(false);
const isLoadingSession = ref(false);
const isUpdatingSession = ref(false);
const isDeletingSession = ref(false);
const mediaRecorder = ref<MediaRecorder | null>(null);
const mediaStream = ref<MediaStream | null>(null);
const savedExamplesCount = ref(0);
const audioFileInput = ref<HTMLInputElement | null>(null);
const isSpacebarHeld = ref(false);
const stopRecordingWhenReady = ref(false);
const conversationViewport = ref<HTMLElement | null>(null);
const sessions = ref<SessionSummary[]>([]);
const voiceEnrollmentError = ref<string | null>(null);
const isLoadingVoiceEnrollment = ref(false);
const isUploadingVoiceSample = ref(false);
const isFinalizingVoiceEnrollment = ref(false);
const isEnrollmentRecording = ref(false);
const isPreparingEnrollmentRecording = ref(false);
const enrollmentMediaRecorder = ref<MediaRecorder | null>(null);
const enrollmentMediaStream = ref<MediaStream | null>(null);
const enrollmentAudioFileInput = ref<HTMLInputElement | null>(null);
const voiceProfileName = ref('My voice');
const sampleTargetCount = ref(5);
const activeVoiceProfile = ref<VoiceEnrollmentProfile | null>(null);
const draftVoiceProfile = ref<VoiceEnrollmentProfile | null>(null);
const deletingVoiceSampleIds = ref<number[]>([]);

const textareaClass =
    'min-h-28 w-full rounded-xl border border-input bg-background/80 px-4 py-3 text-sm leading-6 shadow-xs outline-none transition focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-60';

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
    { label: 'Mode', value: isRecording.value ? 'Recording' : isPreparingRecording.value ? 'Arming' : isSending.value || isCreatingSession.value ? 'Processing' : 'Ready' },
]);
const activeSessionSummary = computed(() => sessions.value.find((candidate) => candidate.id === sessionId.value) ?? null);
const sessionSelectValue = computed(() => (sessionId.value === null ? '' : String(sessionId.value)));
const sessionLanguageSelectValue = computed(() => (sessionLanguageId.value === null ? '' : String(sessionLanguageId.value)));
const canManageSessions = computed(() => !isSending.value && !isRecording.value && !isPreparingRecording.value);
const currentEnrollmentProfile = computed(() => draftVoiceProfile.value ?? activeVoiceProfile.value);
const enrollmentProgressLabel = computed(() => {
    const profile = currentEnrollmentProfile.value;
    const sampleCount = profile?.sample_count ?? 0;

    return `${sampleCount}/${sampleTargetCount.value} samples`;
});
const canFinalizeEnrollment = computed(() => {
    const profile = currentEnrollmentProfile.value;

    return !!profile && profile.sample_count > 0 && !isUploadingVoiceSample.value && !isFinalizingVoiceEnrollment.value;
});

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

function clearActiveSession(options: { clearSubject?: boolean } = {}): void {
    sessionId.value = null;
    savedExamplesCount.value = 0;
    typedFallback.value = '';
    sessionLanguageId.value = initialLanguageId.value;
    replaceTurns([]);

    if (options.clearSubject ?? true) {
        sessionSubject.value = '';
    }
}

async function loadSessions(preferredSessionId: number | null = sessionId.value): Promise<void> {
    isLoadingSessions.value = true;
    sessionsError.value = null;

    try {
        const response = await fetch('/api/training/sessions', {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as SessionListSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The training sessions could not be loaded.'));
        }

        sessions.value = (payload as SessionListSuccess).data;

        if (preferredSessionId !== null && !sessions.value.some((candidate) => candidate.id === preferredSessionId)) {
            clearActiveSession();
        }
    } catch (error) {
        sessionsError.value = error instanceof Error ? error.message : 'The training sessions could not be loaded.';
    } finally {
        isLoadingSessions.value = false;
    }
}

function confirmationLabel(confirmationType: ConfirmationType | null): string | null {
    if (confirmationType === null) {
        return null;
    }

    return {
        pending: 'Pending',
        accepted: 'Accepted',
        corrected: 'Corrected',
    }[confirmationType];
}

function confirmationDetail(confirmationType: ConfirmationType | null): string | null {
    if (confirmationType === null) {
        return null;
    }

    return {
        pending: 'Stored for review. This turn is excluded from retrieval memory until you confirm or correct it.',
        accepted: 'Auto-accepted as trusted memory from a high-confidence transcript.',
        corrected: 'User-corrected ground truth. This turn is trusted memory.',
    }[confirmationType];
}

function confirmationBadgeClass(confirmationType: ConfirmationType | null): string {
    if (confirmationType === 'corrected') {
        return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200';
    }

    if (confirmationType === 'accepted') {
        return 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-200';
    }

    return 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200';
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

function languageLabel(language: LanguageOption | null | undefined): string {
    if (!language) {
        return 'Unspecified';
    }

    return [language.flag_emoji, language.native_name, `(${language.code})`].filter(Boolean).join(' ');
}

function applySessionDetail(session: SessionDetailSuccess['data']): void {
    sessionId.value = session.id;
    sessionSubject.value = session.subject ?? '';
    sessionLanguageId.value = session.language_id ?? initialLanguageId.value;
    savedExamplesCount.value = session.saved_examples_count;
    typedFallback.value = '';

    replaceTurns(
        session.turns.map((turn) => ({
            id: turn.id,
            userMessageId: turn.user_message_id,
            assistantMessageId: turn.assistant_message_id,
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
            voiceProfileId: turn.voice_profile_id,
            debug: turn.debug,
            activeTab: turn.is_trainable ? (turn.confirmation_type === 'corrected' ? 'overwrite' : 'understood') : 'raw',
            isSaving: false,
            isAccepting: false,
            isSaved: turn.is_saved,
            confirmationType: turn.confirmation_type,
            isDeleting: false,
            saveError: null,
            deleteError: null,
        })),
    );
}

async function loadSession(sessionToLoadId: number): Promise<void> {
    if (isLoadingSession.value) {
        return;
    }

    isLoadingSession.value = true;
    sessionError.value = null;
    generalError.value = null;

    try {
        const response = await fetch(`/api/training/sessions/${sessionToLoadId}`, {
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
        await loadSessions(sessionToLoadId);
        scrollConversationToBottom();
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The session could not be loaded.';
    } finally {
        isLoadingSession.value = false;
    }
}

async function loadVoiceEnrollment(): Promise<void> {
    isLoadingVoiceEnrollment.value = true;
    voiceEnrollmentError.value = null;

    try {
        const response = await fetch('/api/training/voice-enrollment', {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as VoiceEnrollmentStatusSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The voice enrollment status could not be loaded.'));
        }

        const data = (payload as VoiceEnrollmentStatusSuccess).data;
        sampleTargetCount.value = data.sample_target_count;
        activeVoiceProfile.value = data.active_profile;
        draftVoiceProfile.value = data.draft_profile;
        voiceProfileName.value = data.draft_profile?.name ?? data.active_profile?.name ?? 'My voice';
    } catch (error) {
        voiceEnrollmentError.value = error instanceof Error ? error.message : 'The voice enrollment status could not be loaded.';
    } finally {
        isLoadingVoiceEnrollment.value = false;
    }
}

async function createSession(): Promise<void> {
    if (isCreatingSession.value || isSending.value) {
        return;
    }

    isCreatingSession.value = true;
    sessionError.value = null;
    generalError.value = null;

    try {
        const response = await fetch(TrainingSessionController.url(), {
            method: 'POST',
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

        const payload = (await response.json()) as CreateSessionSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The session could not be created.'));
        }

        clearActiveSession({ clearSubject: false });
        sessionId.value = (payload as CreateSessionSuccess).data.id;
        sessionLanguageId.value = (payload as CreateSessionSuccess).data.language_id ?? sessionLanguageId.value;
        sessionSubject.value = (payload as CreateSessionSuccess).data.subject ?? sessionSubject.value.trim();
        await loadSessions(sessionId.value);
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The session could not be created.';
    } finally {
        isCreatingSession.value = false;
    }
}

function parseApiError(payload: ApiErrorPayload, fallback: string): string {
    const firstValidationError = payload.errors ? Object.values(payload.errors).flat()[0] : null;

    return firstValidationError ?? payload.message ?? fallback;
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

function stopStream(): void {
    mediaStream.value?.getTracks().forEach((track) => track.stop());
    mediaStream.value = null;
    mediaRecorder.value = null;
    isRecording.value = false;
    isPreparingRecording.value = false;
}

function stopEnrollmentStream(): void {
    enrollmentMediaStream.value?.getTracks().forEach((track) => track.stop());
    enrollmentMediaStream.value = null;
    enrollmentMediaRecorder.value = null;
    isEnrollmentRecording.value = false;
    isPreparingEnrollmentRecording.value = false;
}

async function startEnrollmentRecording(): Promise<void> {
    if (!supportsRecording.value || isEnrollmentRecording.value || isPreparingEnrollmentRecording.value || isUploadingVoiceSample.value) {
        return;
    }

    try {
        voiceEnrollmentError.value = null;
        isPreparingEnrollmentRecording.value = true;

        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        const chunks: Blob[] = [];
        const recorder = new MediaRecorder(stream);

        recorder.ondataavailable = (event) => {
            if (event.data.size > 0) {
                chunks.push(event.data);
            }
        };

        recorder.onstop = async () => {
            stopEnrollmentStream();

            const audioBlob = new Blob(chunks, { type: recorder.mimeType || 'audio/webm' });

            if (!audioBlob.size) {
                voiceEnrollmentError.value = 'No enrollment audio was captured.';
                return;
            }

            await submitVoiceEnrollmentSample(
                new File([audioBlob], `voice-sample-${Date.now()}.webm`, { type: audioBlob.type || 'audio/webm' }),
            );
        };

        enrollmentMediaStream.value = stream;
        enrollmentMediaRecorder.value = recorder;
        isEnrollmentRecording.value = true;
        isPreparingEnrollmentRecording.value = false;
        recorder.start();
    } catch {
        voiceEnrollmentError.value = 'Microphone access failed for voice enrollment.';
        stopEnrollmentStream();
    }
}

function stopEnrollmentRecording(): void {
    if (!enrollmentMediaRecorder.value || !isEnrollmentRecording.value) {
        return;
    }

    enrollmentMediaRecorder.value.stop();
}

async function submitVoiceEnrollmentSample(audioFile: File): Promise<void> {
    isUploadingVoiceSample.value = true;
    voiceEnrollmentError.value = null;

    const formData = new FormData();
    formData.append('audio', audioFile);
    formData.append('name', voiceProfileName.value.trim() || 'My voice');

    if (draftVoiceProfile.value) {
        formData.append('voice_profile_id', String(draftVoiceProfile.value.id));
    }

    try {
        const response = await fetch('/api/training/voice-enrollment/samples', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: formData,
        });

        const payload = (await response.json()) as VoiceEnrollmentSampleSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The voice sample could not be saved.'));
        }

        draftVoiceProfile.value = (payload as VoiceEnrollmentSampleSuccess).data;
        if (!activeVoiceProfile.value && draftVoiceProfile.value.is_active) {
            activeVoiceProfile.value = draftVoiceProfile.value;
        }
    } catch (error) {
        voiceEnrollmentError.value = error instanceof Error ? error.message : 'The voice sample could not be saved.';
    } finally {
        isUploadingVoiceSample.value = false;
    }
}

async function handleVoiceSampleSelection(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file || isUploadingVoiceSample.value) {
        return;
    }

    await submitVoiceEnrollmentSample(file);
    input.value = '';
}

async function finalizeVoiceEnrollment(): Promise<void> {
    const profile = currentEnrollmentProfile.value;

    if (!profile || isFinalizingVoiceEnrollment.value) {
        return;
    }

    isFinalizingVoiceEnrollment.value = true;
    voiceEnrollmentError.value = null;

    try {
        const response = await fetch('/api/training/voice-enrollment/finalize', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                voice_profile_id: profile.id,
                name: voiceProfileName.value.trim() || profile.name || 'My voice',
            }),
        });

        const payload = (await response.json()) as VoiceEnrollmentSampleSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The voice profile could not be finalized.'));
        }

        activeVoiceProfile.value = (payload as VoiceEnrollmentSampleSuccess).data;
        draftVoiceProfile.value = null;
    } catch (error) {
        voiceEnrollmentError.value = error instanceof Error ? error.message : 'The voice profile could not be finalized.';
    } finally {
        isFinalizingVoiceEnrollment.value = false;
    }
}

async function deleteVoiceSample(sampleId: number): Promise<void> {
    if (deletingVoiceSampleIds.value.includes(sampleId)) {
        return;
    }

    deletingVoiceSampleIds.value = [...deletingVoiceSampleIds.value, sampleId];
    voiceEnrollmentError.value = null;

    try {
        const response = await fetch(`/api/training/voice-enrollment/samples/${sampleId}`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as VoiceEnrollmentDeleteSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The voice sample could not be deleted.'));
        }

        draftVoiceProfile.value = (payload as VoiceEnrollmentDeleteSuccess).data.profile;
    } catch (error) {
        voiceEnrollmentError.value = error instanceof Error ? error.message : 'The voice sample could not be deleted.';
    } finally {
        deletingVoiceSampleIds.value = deletingVoiceSampleIds.value.filter((value) => value !== sampleId);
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

async function sendTypedFallback(): Promise<void> {
    const message = typedFallback.value.trim();

    if (!message || isSending.value) {
        typedFallbackError.value = 'Type a fallback message if you are not sending audio.';
        return;
    }

    typedFallbackError.value = null;
    await submitTypedTurn(message);
}

async function submitAudioTurn(audioBlob: Blob | File, audioUrl: string): Promise<void> {
    isSending.value = true;
    generalError.value = null;

    const formData = new FormData();

    formData.append('audio', audioBlob instanceof File ? audioBlob : new File([audioBlob], `training-${Date.now()}.webm`, { type: audioBlob.type || 'audio/webm' }));

    if (sessionId.value !== null) {
        formData.append('session_id', String(sessionId.value));
    }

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
        void loadSessions(turns.length ? sessionId.value : null);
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
        void loadSessions(turns.length ? sessionId.value : null);
    } catch (error) {
        generalError.value = error instanceof Error ? error.message : 'The training request failed.';
    } finally {
        isSending.value = false;
    }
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
        voiceProfileId: null,
        debug: turn.debug ?? null,
        activeTab: (turn.user_message.speaker_type ?? turn.speaker_type) === 'user' ? 'understood' : 'raw',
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
        const response = await fetch(`/api/training/messages/${turn.userMessageId}/accept`, {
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

        void loadSessions(sessionId.value);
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
                metadata: { source: 'training-mode-ui' },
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
        turn.activeTab = 'overwrite';

        if (!wasSaved) {
            savedExamplesCount.value += 1;
        }

        void loadSessions(sessionId.value);

        if (assistantMessage?.content) {
            speakAssistantReply(assistantMessage.content);
        }
    } catch (error) {
        turn.saveError = error instanceof Error ? error.message : 'The correction could not be saved.';
    } finally {
        turn.isSaving = false;
    }
}

async function deleteTurn(turn: TrainingTurn): Promise<void> {
    if (turn.isDeleting) {
        return;
    }

    turn.isDeleting = true;
    turn.deleteError = null;

    try {
        const response = await fetch(`/api/training/messages/${turn.userMessageId}`, {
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

        void loadSessions(sessionId.value);
    } catch (error) {
        turn.deleteError = error instanceof Error ? error.message : 'The turn could not be deleted.';
    } finally {
        turn.isDeleting = false;
    }
}

async function updateSession(): Promise<void> {
    if (sessionId.value === null || isUpdatingSession.value) {
        return;
    }

    isUpdatingSession.value = true;
    sessionError.value = null;

    try {
        const response = await fetch(`/api/training/sessions/${sessionId.value}`, {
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
        await loadSessions(sessionId.value);
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The session could not be updated.';
    } finally {
        isUpdatingSession.value = false;
    }
}

async function deleteSession(): Promise<void> {
    if (sessionId.value === null || isDeletingSession.value) {
        return;
    }

    isDeletingSession.value = true;
    sessionError.value = null;

    try {
        const response = await fetch(`/api/training/sessions/${sessionId.value}`, {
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

        clearActiveSession();
        await loadSessions(null);
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The session could not be deleted.';
    } finally {
        isDeletingSession.value = false;
    }
}

async function handleSessionSelection(event: Event): Promise<void> {
    const target = event.target as HTMLSelectElement;

    if (target.value === '') {
        clearActiveSession();
        return;
    }

    await loadSession(Number(target.value));
}

function handleSessionLanguageSelection(event: Event): void {
    const target = event.target as HTMLSelectElement;

    sessionLanguageId.value = target.value === '' ? null : Number(target.value);
}

onMounted(() => {
    window.addEventListener('keydown', handleWindowKeydown);
    window.addEventListener('keyup', handleWindowKeyup);
    void loadSessions();
    void loadVoiceEnrollment();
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
    stopEnrollmentStream();
});
</script>

<template>
    <Head title="Training Mode" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4">
            <section class="rounded-[2rem] border border-border/70 bg-[linear-gradient(135deg,rgba(7,89,133,0.96),rgba(14,116,144,0.9),rgba(245,158,11,0.34))] px-6 py-8 text-white shadow-sm">
                <div class="grid gap-6 lg:grid-cols-[1.5fr_0.9fr]">
                    <div class="space-y-4">
                        <Badge class="bg-white/14 text-white hover:bg-white/14">Voice-first Training</Badge>
                        <h1 class="max-w-3xl text-3xl font-semibold tracking-tight sm:text-4xl">
                            Speak naturally, keep the raw audio, and correct what Talker thought you meant.
                        </h1>
                        <p class="max-w-2xl text-sm leading-7 text-white/82 sm:text-base">
                            Each turn keeps the uploaded audio, the Laravel AI transcript, the interpreted meaning, and a conversational assistant reply.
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
                                    <Label for="existing-session" class="text-white">Continue a session</Label>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <select
                                            id="existing-session"
                                            :value="sessionSelectValue"
                                            class="h-10 min-w-64 rounded-xl border border-white/20 bg-white/10 px-3 text-sm text-white outline-none transition focus-visible:border-white/40"
                                            :disabled="isLoadingSessions || isLoadingSession || !canManageSessions"
                                            @change="handleSessionSelection"
                                        >
                                            <option value="" class="text-slate-950">New draft session</option>
                                            <option v-for="session in sessions" :key="session.id" :value="session.id" class="text-slate-950">
                                                #{{ session.id }} · {{ session.subject || 'Untitled session' }} · {{ session.turns_count }} turns · {{ languageLabel(session.language) }}
                                            </option>
                                        </select>
                                        <p class="text-sm text-white/70">
                                            {{ isLoadingSessions ? 'Loading sessions…' : isLoadingSession ? 'Loading selected session…' : `${sessions.length} saved session${sessions.length === 1 ? '' : 's'} available` }}
                                        </p>
                                    </div>
                                    <InputError :message="sessionsError ?? undefined" />
                                </div>

                                <div class="mt-4 grid gap-2">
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
                                        :value="sessionLanguageSelectValue"
                                        class="h-10 rounded-xl border border-white/20 bg-white/10 px-3 text-sm text-white outline-none transition focus-visible:border-white/40"
                                        @change="handleSessionLanguageSelection"
                                    >
                                        <option value="" class="text-slate-950">Use default</option>
                                        <option v-for="language in availableLanguages" :key="language.id" :value="language.id" class="text-slate-950">
                                            {{ languageLabel(language) }}
                                        </option>
                                    </select>
                                </div>

                                <div class="mt-4 flex flex-wrap items-center gap-3">
                                    <Button type="button" variant="secondary" :disabled="isCreatingSession || isSending" @click="createSession">
                                        <Spinner v-if="isCreatingSession" />
                                        {{ sessionId ? 'Start another session' : 'Start session' }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        :disabled="sessionId === null || isUpdatingSession || !canManageSessions"
                                        @click="updateSession"
                                    >
                                        <Spinner v-if="isUpdatingSession" />
                                        Rename session
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        :disabled="sessionId === null || isDeletingSession || !canManageSessions"
                                        @click="deleteSession"
                                    >
                                        <Spinner v-if="isDeletingSession" />
                                        Delete session
                                    </Button>
                                    <p class="text-sm text-white/70">
                                        {{
                                            sessionId
                                                ? `Active session #${sessionId}${sessionSubject ? ` • ${sessionSubject}` : ''}${sessionLanguageId ? ` • ${languageLabel(availableLanguages.find((language) => language.id === sessionLanguageId) ?? null)}` : ''}`
                                                : 'Create a session now, select one from the list, or let the first turn create one automatically.'
                                        }}
                                    </p>
                                </div>
                                <p v-if="activeSessionSummary?.last_message_preview" class="mt-3 text-sm text-white/70">
                                    Last activity: {{ activeSessionSummary.last_message_preview }}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </section>

            <div class="grid gap-6">
                <div class="space-y-6">
                    <Card class="border-border/70">
                        <CardHeader>
                            <CardTitle>Voice enrollment</CardTitle>
                            <CardDescription>Enroll a few short samples so Talker can decide whether a recorded turn is yours, someone else’s, or still uncertain.</CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-5">
                            <Alert v-if="voiceEnrollmentError" variant="destructive">
                                <AlertTitle>Voice enrollment failed</AlertTitle>
                                <AlertDescription>{{ voiceEnrollmentError }}</AlertDescription>
                            </Alert>

                            <div class="grid gap-4 lg:grid-cols-[1.1fr_0.9fr]">
                                <div class="rounded-3xl border border-border/70 bg-muted/30 p-5">
                                    <div class="flex flex-wrap items-center gap-3">
                                        <Badge :class="activeVoiceProfile ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200'">
                                            {{ activeVoiceProfile ? 'Active profile enrolled' : 'No active profile' }}
                                        </Badge>
                                        <p class="text-sm text-muted-foreground">
                                            {{ isLoadingVoiceEnrollment ? 'Loading enrollment status…' : enrollmentProgressLabel }}
                                        </p>
                                    </div>

                                    <div class="mt-4 grid gap-2">
                                        <Label for="voice-profile-name">Profile name</Label>
                                        <Input id="voice-profile-name" v-model="voiceProfileName" type="text" placeholder="My voice" />
                                    </div>

                                    <input ref="enrollmentAudioFileInput" type="file" accept="audio/*,.wav,.mp3,.m4a,.webm,.ogg"
                                        class="hidden" @change="handleVoiceSampleSelection">

                                    <div class="mt-4 flex flex-wrap items-center gap-3">
                                        <Button type="button" class="h-11 min-w-36" :disabled="!supportsRecording || isEnrollmentRecording || isPreparingEnrollmentRecording || isUploadingVoiceSample" @click="startEnrollmentRecording">
                                            <Mic class="mr-2 size-4" /> Record sample
                                        </Button>
                                        <Button type="button" variant="secondary" class="h-11 min-w-36" :disabled="!isEnrollmentRecording" @click="stopEnrollmentRecording">
                                            <Square class="mr-2 size-4" /> Stop
                                        </Button>
                                        <Button type="button" variant="secondary" class="h-11 min-w-36" :disabled="isUploadingVoiceSample" @click="enrollmentAudioFileInput?.click()">
                                            Upload sample
                                        </Button>
                                        <Button type="button" variant="secondary" class="h-11 min-w-36" :disabled="!canFinalizeEnrollment" @click="finalizeVoiceEnrollment">
                                            <Spinner v-if="isFinalizingVoiceEnrollment" />
                                            Finalize enrollment
                                        </Button>
                                    </div>

                                    <p class="mt-4 text-sm leading-6 text-muted-foreground">
                                        {{ activeVoiceProfile ? `Active voice profile: ${activeVoiceProfile.name || 'My voice'} (${activeVoiceProfile.sample_count} samples)` : 'Without an active profile, recorded audio turns are classified as Unknown and will not be interpreted automatically.' }}
                                    </p>
                                </div>

                                <div class="rounded-3xl border border-border/70 bg-background p-5">
                                    <p class="text-sm font-medium">Recorded samples</p>
                                    <div v-if="!currentEnrollmentProfile || currentEnrollmentProfile.samples.length === 0" class="mt-3 rounded-2xl border border-dashed border-border/70 bg-muted/20 p-4 text-sm text-muted-foreground">
                                        No samples yet. Record or upload a few short utterances to build the profile embedding.
                                    </div>

                                    <ul v-else class="mt-3 space-y-3">
                                        <li v-for="sample in currentEnrollmentProfile.samples" :key="sample.id" class="flex items-center justify-between gap-3 rounded-2xl border border-border/70 px-4 py-3">
                                            <div class="space-y-1">
                                                <p class="text-sm font-medium">Sample #{{ sample.id }}</p>
                                                <p class="text-xs text-muted-foreground">
                                                    {{ sample.duration_ms ? `${Math.round(sample.duration_ms / 100) / 10}s` : 'Duration unavailable' }}
                                                </p>
                                            </div>
                                            <Button type="button" variant="ghost" size="sm" :disabled="deletingVoiceSampleIds.includes(sample.id)" @click="deleteVoiceSample(sample.id)">
                                                <Spinner v-if="deletingVoiceSampleIds.includes(sample.id)" />
                                                <Trash2 v-else class="size-4" />
                                            </Button>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card class="border-border/70">
                        <CardHeader>
                            <CardTitle>Conversation</CardTitle>
                            <CardDescription>The session reads like a normal chat, while each user message still exposes the raw transcript, interpreted meaning, and overwrite state.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div v-if="turns.length === 0" class="rounded-2xl border border-dashed border-border/80 bg-muted/30 p-6 text-sm leading-6 text-muted-foreground">
                                Record a spoken turn or use the typed fallback. The backend will preserve the audio, transcribe it through Laravel AI, infer the intended meaning, and respond conversationally.
                            </div>

                            <div v-else ref="conversationViewport" class="space-y-6 rounded-[2rem] border border-border/70 bg-muted/15 p-4 sm:p-6">
                                <div v-for="turn in turns" :key="turn.id" class="space-y-3">
                                    <div class="flex justify-end">
                                        <article class="w-full max-w-3xl rounded-[2rem] border border-cyan-200/80 bg-cyan-50/90 p-4 text-slate-950 shadow-sm dark:border-cyan-950/80 dark:bg-cyan-950/35 dark:text-white">
                                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-cyan-300/70 pb-3 dark:border-cyan-900/80">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <Badge :class="speakerBadgeClass(turn.speakerType)">
                                                        {{ speakerLabel(turn.speakerType) }}
                                                    </Badge>
                                                    <button
                                                        type="button"
                                                        class="rounded-full px-3 py-1.5 text-xs font-medium transition"
                                                        :class="turn.activeTab === 'raw' ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950' : 'bg-white/80 text-slate-700 hover:bg-white dark:bg-slate-900/70 dark:text-slate-300 dark:hover:bg-slate-900'"
                                                        @click="turn.activeTab = 'raw'"
                                                    >
                                                        Raw transcript
                                                    </button>
                                                    <button
                                                        v-if="turn.speakerType === 'user'"
                                                        type="button"
                                                        class="rounded-full px-3 py-1.5 text-xs font-medium transition"
                                                        :class="turn.activeTab === 'understood' ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950' : 'bg-white/80 text-slate-700 hover:bg-white dark:bg-slate-900/70 dark:text-slate-300 dark:hover:bg-slate-900'"
                                                        @click="turn.activeTab = 'understood'"
                                                    >
                                                        What I understood
                                                    </button>
                                                    <button
                                                        v-if="turn.speakerType === 'user'"
                                                        type="button"
                                                        class="rounded-full px-3 py-1.5 text-xs font-medium transition"
                                                        :class="turn.activeTab === 'overwrite' ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950' : 'bg-white/80 text-slate-700 hover:bg-white dark:bg-slate-900/70 dark:text-slate-300 dark:hover:bg-slate-900'"
                                                        @click="turn.activeTab = 'overwrite'"
                                                    >
                                                        Overwrite
                                                    </button>
                                                </div>

                                                <div class="flex items-center gap-2">
                                                    <Badge
                                                        v-if="turn.confirmationType && turn.speakerType === 'user'"
                                                        :class="confirmationBadgeClass(turn.confirmationType)"
                                                    >
                                                        {{ confirmationLabel(turn.confirmationType) }}
                                                    </Badge>
                                                    <Button
                                                        v-if="turn.confirmationType === 'pending' && turn.speakerType === 'user'"
                                                        type="button"
                                                        variant="secondary"
                                                        size="sm"
                                                        class="h-8"
                                                        :disabled="turn.isAccepting"
                                                        @click="acceptTurn(turn)"
                                                    >
                                                        <Spinner v-if="turn.isAccepting" />
                                                        <span v-else>Accept</span>
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        class="h-8 px-2 text-slate-600 hover:text-slate-950 dark:text-slate-300 dark:hover:text-white"
                                                        :disabled="turn.isDeleting"
                                                        aria-label="Delete turn"
                                                        title="Delete turn"
                                                        @click="deleteTurn(turn)"
                                                    >
                                                        <Spinner v-if="turn.isDeleting" />
                                                        <Trash2 v-else class="size-4" />
                                                    </Button>
                                                </div>
                                            </div>

                                            <div class="mt-4 space-y-4">
                                                <div v-if="turn.activeTab === 'raw'" class="space-y-4">
                                                    <p
                                                        class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-600 dark:text-slate-300"
                                                    >
                                                        Transcript confidence: {{ transcriptConfidenceLabel(turn.transcriptConfidence) }}
                                                    </p>
                                                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-600 dark:text-slate-300">
                                                        Speaker: {{ speakerLabel(turn.speakerType) }}<span v-if="turn.speakerConfidence !== null"> · {{ Math.round(turn.speakerConfidence * 100) }}% match</span>
                                                    </p>
                                                    <p class="text-sm leading-7">{{ turn.rawTranscript }}</p>
                                                    <p v-if="turn.speakerType !== 'user'" class="text-xs leading-6 text-slate-600 dark:text-slate-300">
                                                        This turn was stored as conversation context only. Interpretation, correction, and training memory were skipped because the speaker was classified as {{ speakerLabel(turn.speakerType).toLowerCase() }}.
                                                    </p>

                                                    <div v-if="turn.audioUrl" class="rounded-2xl border border-cyan-200/80 bg-white/80 p-3 dark:border-cyan-900/80 dark:bg-slate-950/40">
                                                        <div class="mb-2 flex items-center gap-2 text-xs font-medium uppercase tracking-[0.18em] text-muted-foreground">
                                                            <Volume2 class="size-4" /> Playback
                                                        </div>
                                                        <audio controls :src="turn.audioUrl" class="w-full" />
                                                    </div>
                                                </div>

                                                <div v-else-if="turn.activeTab === 'understood' && turn.speakerType === 'user'" class="space-y-3">
                                                    <p class="text-sm leading-7">{{ turn.interpretedText }}</p>
                                                    <p class="text-xs uppercase tracking-[0.18em] text-slate-600 dark:text-slate-300">
                                                        Canonical message: {{ turn.correction }}
                                                    </p>
                                                    <p v-if="turn.confirmationType" class="text-xs leading-6 text-slate-600 dark:text-slate-300">
                                                        {{ confirmationDetail(turn.confirmationType) }}
                                                    </p>
                                                </div>

                                                <div v-else-if="turn.speakerType === 'user'" class="space-y-3">
                                                    <Label :for="`correction-${turn.id}`" class="text-slate-700 dark:text-slate-200">Overwrite the intended meaning</Label>
                                                    <textarea :id="`correction-${turn.id}`" v-model="turn.correction" :class="textareaClass" />
                                                    <div class="flex flex-wrap items-center gap-3">
                                                        <Button :disabled="turn.isSaving || !turn.correction.trim()" @click="saveCorrection(turn)">
                                                            <Spinner v-if="turn.isSaving" />
                                                            {{ turn.confirmationType === 'corrected' ? 'Update correction' : 'Save correction' }}
                                                        </Button>
                                                        <InputError :message="turn.saveError ?? undefined" />
                                                    </div>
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

                                    <details v-if="turn.debug" class="rounded-xl border border-dashed border-border/80 bg-background/70 px-4 py-3">
                                        <summary class="cursor-pointer text-sm font-medium">Debug provider payloads</summary>
                                        <pre class="mt-3 overflow-x-auto text-xs leading-6 text-muted-foreground">{{ JSON.stringify(turn.debug, null, 2) }}</pre>
                                    </details>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                     <Card class="border-border/70">
                        <CardHeader>
                            <CardTitle>Speak a turn</CardTitle>
                            <CardDescription>Recording is the primary path. Stop recording and the page uploads the raw
                                audio immediately.</CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-5">
                            <Alert v-if="generalError" variant="destructive">
                                <AlertTitle>Request failed</AlertTitle>
                                <AlertDescription>{{ generalError }}</AlertDescription>
                            </Alert>

                            <div class="grid gap-4 lg:grid-cols-[1.2fr_0.8fr]">
                                <div class="rounded-3xl border border-border/70 bg-muted/30 p-5">
                                    <input ref="audioFileInput" type="file" accept="audio/*,.wav,.mp3,.m4a,.webm,.ogg"
                                        class="hidden" @change="handleAudioFileSelection">
                                        <div class="flex flex-wrap gap-3">
                                            <Button type="button" class="h-12 min-w-36"
                                                :disabled="!supportsRecording || isRecording || isPreparingRecording || isSending"
                                                @click="startRecording">
                                                <Mic class="mr-2 size-4" /> Record
                                            </Button>
                                            <Button type="button" variant="secondary" class="h-12 min-w-36"
                                                :disabled="!isRecording" @click="stopRecording">
                                                <Square class="mr-2 size-4" /> Stop
                                            </Button>
                                            <Button type="button" variant="secondary" class="h-12 min-w-36"
                                                :disabled="isSending" @click="audioFileInput?.click()">
                                                Upload audio
                                            </Button>
                                            <span class="self-center text-sm text-muted-foreground">{{ isRecording ?
                                                'Listening… release Space to stop.' : isPreparingRecording ? 'Starting microphone…' : isSending ? 'Uploading…' : 'Ready. Hold Space to record.' }}</span>
                                        </div>
                                        <p v-if="recordingSupportReason"
                                            class="mt-4 text-sm leading-6 text-amber-600 dark:text-amber-400">
                                            {{ recordingSupportReason }}
                                        </p>
                                        <p v-else class="mt-4 text-sm leading-6 text-muted-foreground">
                                            Raw audio is uploaded first. The backend then uses Laravel AI for
                                            transcription before interpretation starts.
                                        </p>
                                </div>

                                <div class="rounded-3xl border border-border/70 bg-background p-5">
                                    <div class="flex items-center gap-2 text-sm font-medium">
                                        <Type class="size-4 text-muted-foreground" /> Typed fallback
                                    </div>
                                    <div class="mt-3 grid gap-2">
                                        <Label for="typed-fallback">Message</Label>
                                        <Input id="typed-fallback" v-model="typedFallback" type="text"
                                            placeholder="Use this only when audio is unavailable" />
                                        <InputError :message="typedFallbackError ?? undefined" />
                                    </div>
                                    <Button type="button" variant="secondary" class="mt-4 w-full" :disabled="isSending"
                                        @click="sendTypedFallback">
                                        <Spinner v-if="isSending && !isRecording" />
                                        Send typed fallback
                                    </Button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
