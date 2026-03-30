<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard, training } from '@/routes';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
    },
];
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4">
            <section
                class="relative overflow-hidden rounded-3xl border border-border/70 bg-[linear-gradient(135deg,rgba(14,116,144,0.14),rgba(250,204,21,0.18),rgba(249,115,22,0.08))] px-6 py-8 sm:px-8"
            >
                <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,rgba(255,255,255,0.65),transparent_32%),radial-gradient(circle_at_bottom_left,rgba(14,116,144,0.1),transparent_36%)]" />
                <div class="relative max-w-3xl space-y-4">
                    <p class="text-sm font-medium uppercase tracking-[0.24em] text-muted-foreground">
                        Talker
                    </p>
                    <h1 class="text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                        Train Talker with real spoken conversation turns.
                    </h1>
                    <p class="max-w-2xl text-base leading-7 text-muted-foreground">
                        Training Mode is now voice-first. Record a spoken turn, review the transcript,
                        inspect the interpreted meaning, and save corrections that later become
                        personalized retrieval examples.
                    </p>
                    <Link
                        :href="training()"
                        class="inline-flex items-center rounded-full bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground shadow-sm transition hover:opacity-90"
                    >
                        Open Training Sessions
                    </Link>
                    <Link
                        href="/live-sessions"
                        class="ml-3 inline-flex items-center rounded-full border border-border/70 bg-background/80 px-5 py-2.5 text-sm font-medium text-foreground shadow-xs transition hover:bg-background"
                    >
                        Open Live Sessions
                    </Link>
                </div>
            </section>

            <div class="grid gap-4 lg:grid-cols-3">
                <Card class="border-border/70">
                    <CardHeader>
                        <CardTitle>Interpret conservatively</CardTitle>
                        <CardDescription>
                            The model is constrained to restate likely meaning, not improvise.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="text-sm leading-6 text-muted-foreground">
                        Each turn now has a transcript, an interpreted meaning, and a normal
                        conversational assistant reply.
                    </CardContent>
                </Card>

                <Card class="border-border/70">
                    <CardHeader>
                        <CardTitle>Correct quickly</CardTitle>
                        <CardDescription>
                            Every interpreted meaning can be corrected and stored as a training example.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="text-sm leading-6 text-muted-foreground">
                        The useful asset is the mismatch between what the model guessed and what the
                        user actually meant.
                    </CardContent>
                </Card>

                <Card class="border-border/70">
                    <CardHeader>
                        <CardTitle>Reuse later</CardTitle>
                        <CardDescription>
                            Saved examples set up the next step: retrieval-backed interpretation.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="text-sm leading-6 text-muted-foreground">
                        Once enough examples exist, similar past corrections can be injected into the
                        prompt for better results.
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
