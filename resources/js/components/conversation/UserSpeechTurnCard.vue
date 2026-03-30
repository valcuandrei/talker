<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Check, Pencil, Volume2, X } from 'lucide-vue-next';
import { USER_TURN_TABS, isLowTranscriptConfidence, isSpeakerUncertain, retrievalSourceLabel } from '@/components/conversation/user-turn';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type ConfirmationType = 'pending' | 'accepted' | 'corrected';
type UserTurnTab = keyof typeof USER_TURN_TABS;

const props = withDefaults(defineProps<{
    activeTab: UserTurnTab;
    rawTranscript: string;
    interpretedText: string | null;
    canonicalText: string;
    transcriptConfidence: number | null;
    speakerConfidence: number | null;
    speakerDecisionScore?: number | null;
    speakerUserThreshold?: number | null;
    speakerUnknownThreshold?: number | null;
    confirmationType: ConfirmationType | null;
    isCorrected: boolean;
    draftCorrection: string;
    isEditing: boolean;
    isSaving: boolean;
    isAccepting?: boolean;
    saveError: string | null;
    showSpeakAloud?: boolean;
    isSpeaking?: boolean;
    showAcceptAction?: boolean;
    retrievalExamplesUsed?: number;
    retrievalSource?: 'text' | 'audio' | 'both' | null;
    timestampLabel?: string | null;
    audioUrl?: string | null;
}>(), {
    speakerDecisionScore: null,
    speakerUserThreshold: null,
    speakerUnknownThreshold: null,
    isAccepting: false,
    showSpeakAloud: false,
    isSpeaking: false,
    showAcceptAction: false,
    retrievalExamplesUsed: 0,
    retrievalSource: null,
    timestampLabel: null,
    audioUrl: null,
});

const emit = defineEmits<{
    'update:activeTab': [value: UserTurnTab];
    'update:draftCorrection': [value: string];
    'start-edit': [];
    'cancel-edit': [];
    'save': [];
    'accept': [];
    'speak-aloud': [];
}>();

const editTextarea = ref<HTMLTextAreaElement | null>(null);
const textareaClass =
    'min-h-24 w-full rounded-xl border border-input bg-background/80 px-4 py-3 text-sm leading-6 shadow-xs outline-none transition focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-60';

const transcriptConfidenceLabel = computed(() => {
    if (props.transcriptConfidence === null || Number.isNaN(props.transcriptConfidence)) {
        return 'Confidence unavailable';
    }

    return `${Math.round(props.transcriptConfidence * 100)}%`;
});

const speakerConfidenceLabel = computed(() => {
    if (props.speakerConfidence === null || Number.isNaN(props.speakerConfidence)) {
        return 'Confidence unavailable';
    }

    return `${Math.round(props.speakerConfidence * 100)}%`;
});

const lowConfidence = computed(() => isLowTranscriptConfidence(props.transcriptConfidence));
const speakerUncertain = computed(() => isSpeakerUncertain(
    props.speakerDecisionScore ?? null,
    props.speakerUserThreshold ?? null,
    props.speakerUnknownThreshold ?? null,
));
const retrievalLabel = computed(() => retrievalSourceLabel(props.retrievalSource));
const currentMeaning = computed(() => props.isCorrected ? props.canonicalText : (props.interpretedText ?? props.canonicalText));

watch(() => props.isEditing, async (isEditing) => {
    if (!isEditing) {
        return;
    }

    await nextTick();
    editTextarea.value?.focus();
    editTextarea.value?.setSelectionRange(editTextarea.value.value.length, editTextarea.value.value.length);
});

function setActiveTab(tab: UserTurnTab): void {
    emit('update:activeTab', tab);
}

function updateDraft(event: Event): void {
    emit('update:draftCorrection', (event.target as HTMLTextAreaElement).value);
}

function handleTextareaKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.preventDefault();
        emit('cancel-edit');
        return;
    }

    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();

        if (!props.isSaving && props.draftCorrection.trim() !== '') {
            emit('save');
        }
    }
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
</script>

<template>
    <article class="w-full rounded-[2rem] border border-border/70 bg-background p-4 shadow-xs">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge class="bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
                        Me
                    </Badge>
                    <Badge v-if="confirmationType" :class="confirmationBadgeClass(confirmationType)">
                        {{ confirmationLabel(confirmationType) }}
                    </Badge>
                    <Badge v-if="lowConfidence" class="bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                        Low transcript confidence
                    </Badge>
                    <Badge v-if="speakerUncertain" class="bg-slate-200 text-slate-800 dark:bg-slate-900 dark:text-slate-200">
                        Speaker uncertain
                    </Badge>
                    <Badge v-if="retrievalExamplesUsed > 0" class="bg-violet-100 text-violet-800 dark:bg-violet-950/60 dark:text-violet-200">
                        Using past examples<span v-if="retrievalLabel"> · {{ retrievalLabel }}</span>
                    </Badge>
                </div>

                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                    <span>Transcript confidence: {{ transcriptConfidenceLabel }}</span>
                    <span>Speaker confidence: {{ speakerConfidenceLabel }}</span>
                    <span v-if="timestampLabel">{{ timestampLabel }}</span>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <slot name="header-actions" />
            </div>
        </div>

        <div class="mt-4 inline-flex rounded-full border border-border/70 bg-muted/30 p-1">
            <button
                v-for="(label, tab) in USER_TURN_TABS"
                :key="tab"
                type="button"
                class="rounded-full px-3 py-1.5 text-xs font-medium transition"
                :class="activeTab === tab ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                @click="setActiveTab(tab as UserTurnTab)"
            >
                {{ label }}
            </button>
        </div>

        <div class="mt-4 space-y-4">
            <div v-if="activeTab === 'raw'" class="space-y-4">
                <p class="text-sm leading-7">{{ rawTranscript }}</p>

                <div v-if="audioUrl" class="rounded-2xl border border-cyan-200/80 bg-white/80 p-3 dark:border-cyan-900/80 dark:bg-slate-950/40">
                    <div class="mb-2 flex items-center gap-2 text-xs font-medium uppercase tracking-[0.18em] text-muted-foreground">
                        Playback
                    </div>
                    <audio controls :src="audioUrl" class="w-full" />
                </div>
            </div>

            <div v-else-if="activeTab === 'understood'" class="space-y-3">
                <p class="text-sm leading-7">
                    {{ interpretedText || canonicalText || rawTranscript }}
                </p>
                <p v-if="retrievalExamplesUsed > 0" class="text-xs leading-6 text-muted-foreground">
                    Similar trusted examples helped interpret this turn.
                </p>
            </div>

            <div v-else class="space-y-3">
                <div v-if="!isEditing" class="space-y-3">
                    <p class="text-sm leading-7">{{ currentMeaning }}</p>

                    <div v-if="isCorrected && interpretedText && interpretedText !== canonicalText" class="rounded-xl border border-dashed border-border/70 bg-background/70 px-3 py-2">
                        <p class="text-xs font-medium uppercase tracking-[0.18em] text-muted-foreground">
                            What I understood first
                        </p>
                        <p class="mt-1 text-sm leading-6 text-foreground">
                            {{ interpretedText }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="showSpeakAloud"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="gap-2"
                            :disabled="isSaving"
                            @click="emit('speak-aloud')"
                        >
                            <Volume2 class="size-4" />
                            {{ isSpeaking ? 'Speaking...' : 'Speak aloud' }}
                        </Button>
                        <Button type="button" variant="outline" size="sm" class="gap-2" @click="emit('start-edit')">
                            <Pencil class="size-4" />
                            {{ isCorrected ? 'Edit meaning' : 'Confirm meaning' }}
                        </Button>
                        <Button
                            v-if="showAcceptAction && confirmationType === 'pending'"
                            type="button"
                            variant="secondary"
                            size="sm"
                            class="gap-2"
                            :disabled="isAccepting"
                            @click="emit('accept')"
                        >
                            <Spinner v-if="isAccepting" class="size-4" />
                            <Check v-else class="size-4" />
                            Accept
                        </Button>
                    </div>
                </div>

                <div v-else class="space-y-3">
                    <textarea
                        ref="editTextarea"
                        :value="draftCorrection"
                        :class="textareaClass"
                        :disabled="isSaving"
                        @input="updateDraft"
                        @keydown="handleTextareaKeydown"
                    />

                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            class="gap-2"
                            :disabled="isSaving || !draftCorrection.trim()"
                            @click="emit('save')"
                        >
                            <Spinner v-if="isSaving" class="size-4" />
                            <Check v-else class="size-4" />
                            {{ isCorrected ? 'Update meaning' : 'Save meaning' }}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="gap-2"
                            :disabled="isSaving"
                            @click="emit('cancel-edit')"
                        >
                            <X class="size-4" />
                            Cancel
                        </Button>
                    </div>

                    <p class="text-xs text-muted-foreground">
                        Press Enter to save or Escape to cancel.
                    </p>
                </div>

                <p v-if="saveError" class="text-sm text-destructive">
                    {{ saveError }}
                </p>
            </div>
        </div>
    </article>
</template>
