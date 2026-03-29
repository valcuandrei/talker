<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { Mic, Plus, Square, Trash2 } from 'lucide-vue-next';
import DeleteVoiceSampleController from '@/actions/App/Http/Controllers/Api/DeleteVoiceSampleController';
import FinalizeVoiceEnrollmentController from '@/actions/App/Http/Controllers/Api/FinalizeVoiceEnrollmentController';
import ShowVoiceEnrollmentController from '@/actions/App/Http/Controllers/Api/ShowVoiceEnrollmentController';
import StoreVoiceEnrollmentSampleController from '@/actions/App/Http/Controllers/Api/StoreVoiceEnrollmentSampleController';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard, enrollment, training } from '@/routes';
import type { BreadcrumbItem } from '@/types';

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

type VoiceEnrollmentStatus = {
    sample_target_count: number;
    active_profile: VoiceEnrollmentProfile | null;
    draft_profile: VoiceEnrollmentProfile | null;
};

type VoiceEnrollmentStatusSuccess = {
    data: VoiceEnrollmentStatus;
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

type ApiErrorPayload = {
    message?: string;
    errors?: Record<string, string[]>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Enrollment', href: enrollment() },
];

const props = defineProps<{
    voiceEnrollment: VoiceEnrollmentStatus;
}>();

const sampleTargetCount = ref(props.voiceEnrollment.sample_target_count);
const activeVoiceProfile = ref<VoiceEnrollmentProfile | null>(props.voiceEnrollment.active_profile);
const draftVoiceProfile = ref<VoiceEnrollmentProfile | null>(props.voiceEnrollment.draft_profile);
const voiceProfileName = ref(props.voiceEnrollment.draft_profile?.name ?? props.voiceEnrollment.active_profile?.name ?? 'My voice');
const voiceEnrollmentError = ref<string | null>(null);
const isLoadingVoiceEnrollment = ref(false);
const isUploadingVoiceSample = ref(false);
const isFinalizingVoiceEnrollment = ref(false);
const deletingVoiceSampleIds = ref<number[]>([]);
const isCreateDialogOpen = ref(false);
const enrollmentAudioFileInput = ref<HTMLInputElement | null>(null);
const enrollmentMediaRecorder = ref<MediaRecorder | null>(null);
const enrollmentMediaStream = ref<MediaStream | null>(null);
const isEnrollmentRecording = ref(false);
const isPreparingEnrollmentRecording = ref(false);

const currentEnrollmentProfile = computed(() => draftVoiceProfile.value ?? activeVoiceProfile.value);
const enrollmentProgressLabel = computed(() => {
    const sampleCount = currentEnrollmentProfile.value?.sample_count ?? 0;

    return `${sampleCount}/${sampleTargetCount.value} samples`;
});
const canFinalizeEnrollment = computed(() => {
    const profile = currentEnrollmentProfile.value;

    return !!profile && profile.sample_count > 0 && !isUploadingVoiceSample.value && !isFinalizingVoiceEnrollment.value;
});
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
        return 'Microphone recording requires HTTPS or localhost.';
    }

    if (!('MediaRecorder' in window) || !navigator.mediaDevices?.getUserMedia) {
        return 'This browser does not support microphone recording here.';
    }

    return null;
});

function parseApiError(payload: ApiErrorPayload, fallback: string): string {
    const firstValidationError = payload.errors ? Object.values(payload.errors).flat()[0] : null;

    return firstValidationError ?? payload.message ?? fallback;
}

async function loadVoiceEnrollment(): Promise<void> {
    isLoadingVoiceEnrollment.value = true;
    voiceEnrollmentError.value = null;

    try {
        const response = await fetch(ShowVoiceEnrollmentController.url(), {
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
        const response = await fetch(StoreVoiceEnrollmentSampleController.url(), {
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
        isCreateDialogOpen.value = false;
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

async function finalizeVoiceEnrollment(): Promise<void> {
    const profile = currentEnrollmentProfile.value;

    if (!profile || isFinalizingVoiceEnrollment.value) {
        return;
    }

    isFinalizingVoiceEnrollment.value = true;
    voiceEnrollmentError.value = null;

    try {
        const response = await fetch(FinalizeVoiceEnrollmentController.url(), {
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
        const response = await fetch(DeleteVoiceSampleController.url(sampleId), {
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

function formatDuration(durationMs: number | null): string {
    if (durationMs === null) {
        return 'Unavailable';
    }

    return `${Math.round(durationMs / 100) / 10}s`;
}

function formatDate(value: string | null): string {
    if (!value) {
        return 'Just now';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

onBeforeUnmount(() => {
    stopEnrollmentStream();
});
</script>

<template>
    <Head title="Enrollment" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4">
            <section class="rounded-[2rem] border border-border/70 bg-[linear-gradient(135deg,rgba(2,132,199,0.96),rgba(14,116,144,0.88),rgba(255,255,255,0.16))] px-6 py-8 text-white shadow-sm">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div class="space-y-3">
                        <Badge class="bg-white/14 text-white hover:bg-white/14">Voice Enrollment</Badge>
                        <h1 class="max-w-3xl text-3xl font-semibold tracking-tight sm:text-4xl">
                            Enroll a few short samples so Talker knows when the speaker is you.
                        </h1>
                        <p class="max-w-2xl text-sm leading-7 text-white/82 sm:text-base">
                            Non-user turns stay as context only. User turns can proceed into interpretation, correction, and training memory.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <Button variant="secondary" class="bg-white text-slate-950 hover:bg-white/90" as-child>
                            <Link :href="training()">Open Training</Link>
                        </Button>
                        <Dialog :open="isCreateDialogOpen" @update:open="isCreateDialogOpen = $event">
                            <DialogTrigger as-child>
                                <Button class="bg-slate-950 text-white hover:bg-slate-900 dark:bg-white dark:text-slate-950 dark:hover:bg-white/90">
                                    <Plus class="mr-2 size-4" />
                                    Add sample
                                </Button>
                            </DialogTrigger>
                            <DialogContent class="sm:max-w-xl">
                                <DialogHeader>
                                    <DialogTitle>Add enrollment sample</DialogTitle>
                                    <DialogDescription>
                                        Record or upload a short clip for the active draft profile.
                                    </DialogDescription>
                                </DialogHeader>

                                <div class="space-y-4">
                                    <div class="grid gap-2">
                                        <Label for="voice-profile-name">Profile name</Label>
                                        <Input id="voice-profile-name" v-model="voiceProfileName" type="text" placeholder="My voice" />
                                    </div>

                                    <input
                                        ref="enrollmentAudioFileInput"
                                        type="file"
                                        accept="audio/*,.wav,.mp3,.m4a,.webm,.ogg"
                                        class="hidden"
                                        @change="handleVoiceSampleSelection"
                                    >

                                    <div class="flex flex-wrap gap-3">
                                        <Button
                                            type="button"
                                            :disabled="!supportsRecording || isEnrollmentRecording || isPreparingEnrollmentRecording || isUploadingVoiceSample"
                                            @click="startEnrollmentRecording"
                                        >
                                            <Mic class="mr-2 size-4" />
                                            Record sample
                                        </Button>
                                        <Button type="button" variant="secondary" :disabled="!isEnrollmentRecording" @click="stopEnrollmentRecording">
                                            <Square class="mr-2 size-4" />
                                            Stop
                                        </Button>
                                        <Button type="button" variant="secondary" :disabled="isUploadingVoiceSample" @click="enrollmentAudioFileInput?.click()">
                                            <Spinner v-if="isUploadingVoiceSample" />
                                            <span v-else>Upload sample</span>
                                        </Button>
                                    </div>

                                    <p class="text-sm text-muted-foreground">
                                        {{ recordingSupportReason ?? 'Five short samples is a good starting point.' }}
                                    </p>
                                </div>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>
            </section>

            <Alert v-if="voiceEnrollmentError" variant="destructive">
                <AlertTitle>Voice enrollment failed</AlertTitle>
                <AlertDescription>{{ voiceEnrollmentError }}</AlertDescription>
            </Alert>

            <div class="grid gap-6 lg:grid-cols-[1.1fr_1.4fr]">
                <Card class="border-border/70">
                    <CardHeader>
                        <CardTitle>Profile status</CardTitle>
                        <CardDescription>
                            Finalize a draft profile once you are happy with the sample set.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="flex flex-wrap items-center gap-3">
                            <Badge :class="activeVoiceProfile ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200'">
                                {{ activeVoiceProfile ? 'Active profile enrolled' : 'No active profile' }}
                            </Badge>
                            <p class="text-sm text-muted-foreground">
                                {{ isLoadingVoiceEnrollment ? 'Refreshing…' : enrollmentProgressLabel }}
                            </p>
                        </div>

                        <div class="rounded-3xl border border-border/70 bg-muted/25 p-4">
                            <p class="text-sm font-medium">Current profile</p>
                            <p class="mt-2 text-sm text-muted-foreground">
                                {{ currentEnrollmentProfile?.name || 'My voice' }}
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ activeVoiceProfile ? `Active profile has ${activeVoiceProfile.sample_count} samples.` : 'Without an active profile, recorded turns stay Unknown and do not enter training.' }}
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-3">
                            <Button type="button" variant="secondary" :disabled="isLoadingVoiceEnrollment" @click="loadVoiceEnrollment">
                                Refresh status
                            </Button>
                            <Button type="button" :disabled="!canFinalizeEnrollment" @click="finalizeVoiceEnrollment">
                                <Spinner v-if="isFinalizingVoiceEnrollment" />
                                <span v-else>Finalize enrollment</span>
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card class="border-border/70">
                    <CardHeader>
                        <CardTitle>Enrollment samples</CardTitle>
                        <CardDescription>
                            Recordings stay attached to the draft or active voice profile.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div v-if="!currentEnrollmentProfile || currentEnrollmentProfile.samples.length === 0" class="rounded-2xl border border-dashed border-border/70 bg-muted/20 p-6 text-sm text-muted-foreground">
                            No enrollment samples yet.
                        </div>

                        <div v-else class="overflow-hidden rounded-2xl border border-border/70">
                            <table class="min-w-full divide-y divide-border text-sm">
                                <thead class="bg-muted/40 text-left">
                                    <tr>
                                        <th class="px-4 py-3 font-medium">Sample</th>
                                        <th class="px-4 py-3 font-medium">Duration</th>
                                        <th class="px-4 py-3 font-medium">Recorded</th>
                                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border bg-background">
                                    <tr v-for="sample in currentEnrollmentProfile.samples" :key="sample.id">
                                        <td class="px-4 py-3 font-medium">#{{ sample.id }}</td>
                                        <td class="px-4 py-3 text-muted-foreground">{{ formatDuration(sample.duration_ms) }}</td>
                                        <td class="px-4 py-3 text-muted-foreground">{{ formatDate(sample.created_at) }}</td>
                                        <td class="px-4 py-3 text-right">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                :disabled="deletingVoiceSampleIds.includes(sample.id)"
                                                @click="deleteVoiceSample(sample.id)"
                                            >
                                                <Spinner v-if="deletingVoiceSampleIds.includes(sample.id)" />
                                                <Trash2 v-else class="size-4" />
                                            </Button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
