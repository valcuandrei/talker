<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Pencil, Trash2 } from 'lucide-vue-next';
import DeleteLiveSessionController from '@/actions/App/Http/Controllers/Api/DeleteLiveSessionController';
import LiveSessionIndexController from '@/actions/App/Http/Controllers/Api/LiveSessionIndexController';
import StoreLiveSessionController from '@/actions/App/Http/Controllers/Api/StoreLiveSessionController';
import UpdateLiveSessionController from '@/actions/App/Http/Controllers/Api/UpdateLiveSessionController';
import ShowLiveSessionChatController from '@/actions/App/Http/Controllers/LiveSessions/ShowLiveSessionChatController';
import ShowLiveSessionIndexController from '@/actions/App/Http/Controllers/LiveSessions/ShowLiveSessionIndexController';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type LanguageOption = {
    id: number;
    code: string;
    name: string;
    native_name: string;
    flag_emoji: string | null;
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

type SessionDetail = SessionSummary & {
    turns: unknown[];
};

type SessionListSuccess = {
    data: SessionSummary[];
};

type SessionMutationSuccess = {
    data: SessionDetail;
};

type DeleteSessionSuccess = {
    data: {
        deleted_session_id: number;
    };
};

type ApiErrorPayload = {
    message?: string;
    errors?: Record<string, string[]>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Live Sessions', href: ShowLiveSessionIndexController() },
];

const props = defineProps<{
    defaultLanguageId: number | null;
    languages: LanguageOption[];
    sessions: SessionSummary[];
}>();

const sessions = ref<SessionSummary[]>(props.sessions);
const availableLanguages = computed(() => props.languages ?? []);
const sessionSubject = ref('');
const sessionLanguageId = ref<number | null>(props.defaultLanguageId ?? availableLanguages.value[0]?.id ?? null);
const sessionError = ref<string | null>(null);
const isLoadingSessions = ref(false);
const isSavingSession = ref(false);
const isDeletingSession = ref(false);
const isEditorOpen = ref(false);
const editingSessionId = ref<number | null>(null);
const deleteSessionCandidate = ref<SessionSummary | null>(null);

const isEditing = computed(() => editingSessionId.value !== null);
const editorTitle = computed(() => (isEditing.value ? 'Edit live session' : 'Create live session'));
const editorDescription = computed(() =>
    isEditing.value
        ? 'Update the subject or language without leaving the index page.'
        : 'Create a live conversation workspace, then jump straight into its chat page.',
);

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

function formatDate(value: string | null): string {
    if (!value) {
        return 'Just now';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function sessionSubjectLabel(session: SessionSummary): string {
    return session.subject?.trim() || `Live Session #${session.id}`;
}

function resetEditor(): void {
    editingSessionId.value = null;
    sessionSubject.value = '';
    sessionLanguageId.value = props.defaultLanguageId ?? availableLanguages.value[0]?.id ?? null;
}

function openCreateDialog(): void {
    resetEditor();
    sessionError.value = null;
    isEditorOpen.value = true;
}

function openEditDialog(session: SessionSummary): void {
    editingSessionId.value = session.id;
    sessionSubject.value = session.subject ?? '';
    sessionLanguageId.value = session.language_id;
    sessionError.value = null;
    isEditorOpen.value = true;
}

function upsertSession(summary: SessionSummary): void {
    const existingIndex = sessions.value.findIndex((candidate) => candidate.id === summary.id);

    if (existingIndex === -1) {
        sessions.value.unshift(summary);
        return;
    }

    sessions.value.splice(existingIndex, 1, summary);
    sessions.value.sort((left, right) => (right.updated_at ?? '').localeCompare(left.updated_at ?? '') || right.id - left.id);
}

async function loadSessions(): Promise<void> {
    isLoadingSessions.value = true;
    sessionError.value = null;

    try {
        const response = await fetch(LiveSessionIndexController.url(), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as SessionListSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The live sessions could not be loaded.'));
        }

        sessions.value = (payload as SessionListSuccess).data;
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The live sessions could not be loaded.';
    } finally {
        isLoadingSessions.value = false;
    }
}

async function saveSession(): Promise<void> {
    if (isSavingSession.value) {
        return;
    }

    isSavingSession.value = true;
    sessionError.value = null;

    try {
        const action = isEditing.value
            ? UpdateLiveSessionController.url(editingSessionId.value as number)
            : StoreLiveSessionController.url();

        const response = await fetch(action, {
            method: isEditing.value ? 'PATCH' : 'POST',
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

        const payload = (await response.json()) as SessionMutationSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The live session could not be saved.'));
        }

        const detail = (payload as SessionMutationSuccess).data;

        upsertSession({
            id: detail.id,
            subject: detail.subject,
            language_id: detail.language_id,
            language: detail.language,
            turns_count: detail.turns_count,
            saved_examples_count: detail.saved_examples_count,
            last_message_preview: detail.last_message_preview ?? null,
            updated_at: detail.updated_at ?? new Date().toISOString(),
        });

        isEditorOpen.value = false;

        if (!isEditing.value) {
            resetEditor();
            router.visit(ShowLiveSessionChatController(detail.id));
            return;
        }

        resetEditor();
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The live session could not be saved.';
    } finally {
        isSavingSession.value = false;
    }
}

function requestDeleteSession(session: SessionSummary): void {
    deleteSessionCandidate.value = session;
    sessionError.value = null;
}

function cancelDeleteSession(): void {
    deleteSessionCandidate.value = null;
}

async function confirmDeleteSession(): Promise<void> {
    if (!deleteSessionCandidate.value || isDeletingSession.value) {
        return;
    }

    isDeletingSession.value = true;
    sessionError.value = null;

    try {
        const response = await fetch(DeleteLiveSessionController.url(deleteSessionCandidate.value.id), {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const payload = (await response.json()) as DeleteSessionSuccess | ApiErrorPayload;

        if (!response.ok) {
            throw new Error(parseApiError(payload as ApiErrorPayload, 'The live session could not be deleted.'));
        }

        const deletedId = (payload as DeleteSessionSuccess).data.deleted_session_id;
        sessions.value = sessions.value.filter((session) => session.id !== deletedId);
        deleteSessionCandidate.value = null;
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The live session could not be deleted.';
    } finally {
        isDeletingSession.value = false;
    }
}
</script>

<template>
    <Head title="Live Sessions" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex min-w-0 flex-1 flex-col gap-6 p-4">
            <section class="rounded-[2rem] border border-border/70 bg-[linear-gradient(135deg,rgba(8,47,73,0.96),rgba(14,116,144,0.9),rgba(16,185,129,0.25))] px-6 py-8 text-white shadow-sm">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div class="space-y-3">
                        <p class="text-sm font-medium uppercase tracking-[0.24em] text-white/70">Live Sessions</p>
                        <h1 class="max-w-3xl text-3xl font-semibold tracking-tight sm:text-4xl">
                            Manage live conversation workspaces before dropping into session-scoped chat.
                        </h1>
                        <p class="max-w-2xl text-sm leading-7 text-white/82 sm:text-base">
                            Create, edit, resume, or delete live sessions here. Each row opens its own URL-backed chat page with preserved turns.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <Dialog :open="isEditorOpen" @update:open="isEditorOpen = $event">
                            <DialogTrigger as-child>
                                <Button class="bg-slate-950 text-white hover:bg-slate-900 dark:bg-white dark:text-slate-950 dark:hover:bg-white/90" @click="openCreateDialog">
                                    New live session
                                </Button>
                            </DialogTrigger>
                            <DialogContent class="sm:max-w-lg">
                                <DialogHeader>
                                    <DialogTitle>{{ editorTitle }}</DialogTitle>
                                    <DialogDescription>
                                        {{ editorDescription }}
                                    </DialogDescription>
                                </DialogHeader>

                                <div class="space-y-4">
                                    <div class="grid gap-2">
                                        <Label for="session-subject">Subject</Label>
                                        <Input
                                            id="session-subject"
                                            v-model="sessionSubject"
                                            type="text"
                                            placeholder="Doctor appointment, family dinner, client call..."
                                        />
                                    </div>

                                    <div class="grid gap-2">
                                        <Label for="session-language">Language</Label>
                                        <select
                                            id="session-language"
                                            v-model="sessionLanguageId"
                                            class="h-10 rounded-xl border border-input bg-background px-3 text-sm outline-none transition focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        >
                                            <option :value="null">Use default</option>
                                            <option v-for="language in availableLanguages" :key="language.id" :value="language.id">
                                                {{ languageLabel(language) }}
                                            </option>
                                        </select>
                                    </div>

                                    <div class="flex justify-end gap-2">
                                        <Button type="button" variant="outline" :disabled="isSavingSession" @click="isEditorOpen = false">
                                            Cancel
                                        </Button>
                                        <Button type="button" :disabled="isSavingSession" @click="saveSession">
                                            <Spinner v-if="isSavingSession" />
                                            <span v-else>{{ isEditing ? 'Save changes' : 'Create and open chat' }}</span>
                                        </Button>
                                    </div>
                                </div>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>
            </section>

            <Alert v-if="sessionError" variant="destructive">
                <AlertTitle>Live sessions failed</AlertTitle>
                <AlertDescription>{{ sessionError }}</AlertDescription>
            </Alert>

            <Card class="border-border/70">
                <CardHeader class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <CardTitle>Live sessions</CardTitle>
                        <CardDescription>
                            Create and edit through the shared modal, then jump into the session-scoped chat page.
                        </CardDescription>
                    </div>

                    <Button type="button" variant="secondary" :disabled="isLoadingSessions" @click="loadSessions">
                        <Spinner v-if="isLoadingSessions" />
                        <span v-else>Refresh</span>
                    </Button>
                </CardHeader>
                <CardContent>
                    <div v-if="sessions.length === 0" class="rounded-2xl border border-dashed border-border/70 bg-muted/20 p-6 text-sm text-muted-foreground">
                        No live sessions yet.
                    </div>

                    <div v-else class="space-y-4">
                        <div class="grid gap-3 md:hidden">
                            <article
                                v-for="session in sessions"
                                :key="session.id"
                                class="rounded-2xl border border-border/70 bg-background p-4 shadow-sm"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-xs font-medium uppercase tracking-[0.22em] text-muted-foreground">
                                            Live session #{{ session.id }}
                                        </p>
                                        <h3 class="mt-1 text-base font-semibold leading-tight">
                                            {{ sessionSubjectLabel(session) }}
                                        </h3>
                                    </div>

                                    <Button type="button" size="sm" class="shrink-0" as-child>
                                        <Link :href="ShowLiveSessionChatController(session.id)">Chat</Link>
                                    </Button>
                                </div>

                                <p v-if="session.last_message_preview" class="mt-3 line-clamp-2 text-sm text-muted-foreground">
                                    {{ session.last_message_preview }}
                                </p>

                                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                                    <div>
                                        <dt class="text-xs uppercase tracking-[0.18em] text-muted-foreground">Language</dt>
                                        <dd class="mt-1 font-medium">{{ languageLabel(session.language) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs uppercase tracking-[0.18em] text-muted-foreground">Updated</dt>
                                        <dd class="mt-1 font-medium">{{ formatDate(session.updated_at) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs uppercase tracking-[0.18em] text-muted-foreground">Turns</dt>
                                        <dd class="mt-1 font-medium">{{ session.turns_count }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs uppercase tracking-[0.18em] text-muted-foreground">Saved</dt>
                                        <dd class="mt-1 font-medium">{{ session.saved_examples_count }}</dd>
                                    </div>
                                </dl>

                                <div class="mt-4 flex flex-wrap justify-end gap-2">
                                    <Button type="button" variant="outline" size="sm" @click="openEditDialog(session)">
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button type="button" variant="outline" size="sm" @click="requestDeleteSession(session)">
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </article>
                        </div>

                        <div class="hidden overflow-hidden rounded-2xl border border-border/70 md:block">
                            <table class="min-w-full divide-y divide-border text-sm">
                            <thead class="bg-muted/40 text-left">
                                <tr>
                                    <th class="px-4 py-3 font-medium">ID</th>
                                    <th class="px-4 py-3 font-medium">Subject</th>
                                    <th class="px-4 py-3 font-medium">Language</th>
                                    <th class="px-4 py-3 font-medium">Turns</th>
                                    <th class="px-4 py-3 font-medium">Saved</th>
                                    <th class="px-4 py-3 font-medium">Updated</th>
                                    <th class="px-4 py-3 text-right font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border bg-background">
                                <tr v-for="session in sessions" :key="session.id">
                                    <td class="px-4 py-3 font-medium">#{{ session.id }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium">{{ sessionSubjectLabel(session) }}</div>
                                        <div v-if="session.last_message_preview" class="mt-1 max-w-xs truncate text-xs text-muted-foreground">
                                            {{ session.last_message_preview }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-muted-foreground">{{ languageLabel(session.language) }}</td>
                                    <td class="px-4 py-3 text-muted-foreground">{{ session.turns_count }}</td>
                                    <td class="px-4 py-3 text-muted-foreground">{{ session.saved_examples_count }}</td>
                                    <td class="px-4 py-3 text-muted-foreground">{{ formatDate(session.updated_at) }}</td>
                                    <td class="px-4 py-3">
                                        <div class="flex justify-end gap-2">
                                            <Button type="button" variant="outline" size="sm" @click="openEditDialog(session)">
                                                <Pencil class="size-4" />
                                            </Button>
                                            <Button type="button" variant="outline" size="sm" @click="requestDeleteSession(session)">
                                                <Trash2 class="size-4" />
                                            </Button>
                                            <Button type="button" size="sm" as-child>
                                                <Link :href="ShowLiveSessionChatController(session.id)">Chat</Link>
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                            </table>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Dialog :open="deleteSessionCandidate !== null" @update:open="(open) => !open && cancelDeleteSession()">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Delete live session</DialogTitle>
                        <DialogDescription>
                            This removes the session and its saved turns. The live chat URL for this session will no longer work.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="space-y-3">
                        <div class="rounded-xl border border-border/70 bg-muted/20 px-3 py-3 text-sm text-muted-foreground">
                            {{ deleteSessionCandidate ? sessionSubjectLabel(deleteSessionCandidate) : 'Selected live session' }}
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
