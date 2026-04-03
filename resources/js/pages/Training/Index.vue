<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ShowTrainingChatController from '@/actions/App/Http/Controllers/Training/ShowTrainingChatController';
import TrainingSessionController from '@/actions/App/Http/Controllers/Api/TrainingSessionController';
import TrainingSessionIndexController from '@/actions/App/Http/Controllers/Api/TrainingSessionIndexController';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard, enrollment, training } from '@/routes';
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

type SessionListSuccess = {
    data: SessionSummary[];
};

type CreateSessionSuccess = {
    data: {
        id: number;
        language_id: number | null;
        mode: string;
        subject: string | null;
    };
};

type ApiErrorPayload = {
    message?: string;
    errors?: Record<string, string[]>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Training', href: training() },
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
const isCreatingSession = ref(false);
const isCreateDialogOpen = ref(false);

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

async function loadSessions(): Promise<void> {
    isLoadingSessions.value = true;
    sessionError.value = null;

    try {
        const response = await fetch(TrainingSessionIndexController.url(), {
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
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The training sessions could not be loaded.';
    } finally {
        isLoadingSessions.value = false;
    }
}

async function createSession(): Promise<void> {
    if (isCreatingSession.value) {
        return;
    }

    isCreatingSession.value = true;
    sessionError.value = null;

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

        sessionSubject.value = '';
        sessionLanguageId.value = props.defaultLanguageId ?? availableLanguages.value[0]?.id ?? null;
        isCreateDialogOpen.value = false;
        await loadSessions();
    } catch (error) {
        sessionError.value = error instanceof Error ? error.message : 'The session could not be created.';
    } finally {
        isCreatingSession.value = false;
    }
}
</script>

<template>
    <Head title="Training Sessions" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex min-w-0 flex-1 flex-col gap-6 p-4">
            <section class="rounded-[2rem] border border-border/70 bg-[linear-gradient(135deg,rgba(8,47,73,0.96),rgba(14,116,144,0.9),rgba(245,158,11,0.28))] px-6 py-8 text-white shadow-sm">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div class="space-y-3">
                        <p class="text-sm font-medium uppercase tracking-[0.24em] text-white/70">Training</p>
                        <h1 class="max-w-3xl text-3xl font-semibold tracking-tight sm:text-4xl">
                            Manage training sessions before dropping into chat.
                        </h1>
                        <p class="max-w-2xl text-sm leading-7 text-white/82 sm:text-base">
                            Sessions keep language, subject, and saved turns grouped so the chat page can focus on the conversation itself.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <Button variant="secondary" class="bg-white text-slate-950 hover:bg-white/90" as-child>
                            <Link :href="enrollment()">Voice enrollment</Link>
                        </Button>

                        <Dialog :open="isCreateDialogOpen" @update:open="isCreateDialogOpen = $event">
                            <DialogTrigger as-child>
                                <Button class="bg-slate-950 text-white hover:bg-slate-900 dark:bg-white dark:text-slate-950 dark:hover:bg-white/90">
                                    New session
                                </Button>
                            </DialogTrigger>
                            <DialogContent class="sm:max-w-lg">
                                <DialogHeader>
                                    <DialogTitle>Create training session</DialogTitle>
                                    <DialogDescription>
                                        Pick a subject and language, then open the session from the table.
                                    </DialogDescription>
                                </DialogHeader>

                                <div class="space-y-4">
                                    <div class="grid gap-2">
                                        <Label for="session-subject">Subject</Label>
                                        <Input
                                            id="session-subject"
                                            v-model="sessionSubject"
                                            type="text"
                                            placeholder="Laravel, Marvel, travel, meetings..."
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

                                    <div class="flex justify-end">
                                        <Button type="button" :disabled="isCreatingSession" @click="createSession">
                                            <Spinner v-if="isCreatingSession" />
                                            <span v-else>Create session</span>
                                        </Button>
                                    </div>
                                </div>
                            </DialogContent>
                        </Dialog>
                    </div>
                </div>
            </section>

            <Alert v-if="sessionError" variant="destructive">
                <AlertTitle>Training sessions failed</AlertTitle>
                <AlertDescription>{{ sessionError }}</AlertDescription>
            </Alert>

            <Card class="border-border/70">
                <CardHeader class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <CardTitle>Training sessions</CardTitle>
                        <CardDescription>
                            Each row links into the dedicated chat page for that session.
                        </CardDescription>
                    </div>

                    <Button type="button" variant="secondary" :disabled="isLoadingSessions" @click="loadSessions">
                        <Spinner v-if="isLoadingSessions" />
                        <span v-else>Refresh</span>
                    </Button>
                </CardHeader>
                <CardContent>
                    <div v-if="sessions.length === 0" class="rounded-2xl border border-dashed border-border/70 bg-muted/20 p-6 text-sm text-muted-foreground">
                        No training sessions yet.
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
                                            Session #{{ session.id }}
                                        </p>
                                        <h3 class="mt-1 text-base font-semibold leading-tight">
                                            {{ session.subject || 'Untitled session' }}
                                        </h3>
                                    </div>

                                    <Button type="button" size="sm" class="shrink-0" as-child>
                                        <Link :href="ShowTrainingChatController(session.id)">Chat</Link>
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
                                    <th class="px-4 py-3 text-right font-medium">Chat</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border bg-background">
                                <tr v-for="session in sessions" :key="session.id">
                                    <td class="px-4 py-3 font-medium">#{{ session.id }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium">{{ session.subject || 'Untitled session' }}</div>
                                        <div v-if="session.last_message_preview" class="mt-1 max-w-xs truncate text-xs text-muted-foreground">
                                            {{ session.last_message_preview }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-muted-foreground">{{ languageLabel(session.language) }}</td>
                                    <td class="px-4 py-3 text-muted-foreground">{{ session.turns_count }}</td>
                                    <td class="px-4 py-3 text-muted-foreground">{{ session.saved_examples_count }}</td>
                                    <td class="px-4 py-3 text-muted-foreground">{{ formatDate(session.updated_at) }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <Button type="button" size="sm" as-child>
                                            <Link :href="ShowTrainingChatController(session.id)">Chat</Link>
                                        </Button>
                                    </td>
                                </tr>
                            </tbody>
                            </table>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
