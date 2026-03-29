<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import type { BreadcrumbItem } from '@/types';

type Props = {
    defaultLanguageId: number | null;
    languages: Array<{
        id: number;
        code: string;
        name: string;
        native_name: string;
        flag_emoji: string | null;
    }>;
    mustVerifyEmail: boolean;
    spokenLanguageIds: number[];
    status?: string;
};

defineProps<Props>();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Profile settings',
        href: edit(),
    },
];

const page = usePage();
const user = computed(() => page.props.auth.user);

function languageLabel(language: Props['languages'][number]): string {
    return [language.flag_emoji, language.native_name, `(${language.code})`].filter(Boolean).join(' ');
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Profile settings" />

        <h1 class="sr-only">Profile settings</h1>

        <SettingsLayout>
            <div class="flex flex-col space-y-6">
                <Heading
                    variant="small"
                    title="Profile information"
                    description="Update your name and email address"
                />

                <Form
                    v-bind="ProfileController.update.form()"
                    class="space-y-6"
                    v-slot="{ errors, processing, recentlySuccessful }"
                >
                    <div class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input
                            id="name"
                            class="mt-1 block w-full"
                            name="name"
                            :default-value="user.name"
                            required
                            autocomplete="name"
                            placeholder="Full name"
                        />
                        <InputError class="mt-2" :message="errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            class="mt-1 block w-full"
                            name="email"
                            :default-value="user.email"
                            required
                            autocomplete="username"
                            placeholder="Email address"
                        />
                        <InputError class="mt-2" :message="errors.email" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="default-language">Default language</Label>
                        <select
                            id="default-language"
                            name="default_language_id"
                            :value="defaultLanguageId ?? ''"
                            class="h-10 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none transition focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            <option value="">No default language</option>
                            <option v-for="language in languages" :key="language.id" :value="language.id">
                                {{ languageLabel(language) }}
                            </option>
                        </select>
                        <InputError class="mt-2" :message="errors.default_language_id" />
                    </div>

                    <div class="grid gap-3">
                        <div class="space-y-1">
                            <Label>Spoken languages</Label>
                            <p class="text-sm text-muted-foreground">
                                Select the languages you actively use. The default language will also be kept in this list when you save.
                            </p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <label
                                v-for="language in languages"
                                :key="language.id"
                                class="flex items-center gap-3 rounded-lg border border-border px-3 py-2"
                            >
                                <input
                                    type="checkbox"
                                    name="spoken_language_ids[]"
                                    :value="language.id"
                                    :checked="spokenLanguageIds.includes(language.id)"
                                    class="size-4 rounded border-input text-primary focus:ring-ring"
                                />
                                <span class="text-sm">{{ languageLabel(language) }}</span>
                            </label>
                        </div>
                        <InputError class="mt-1" :message="errors.spoken_language_ids" />
                    </div>

                    <div v-if="mustVerifyEmail && !user.email_verified_at">
                        <p class="-mt-4 text-sm text-muted-foreground">
                            Your email address is unverified.
                            <Link
                                :href="send()"
                                as="button"
                                class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                            >
                                Click here to resend the verification email.
                            </Link>
                        </p>

                        <div
                            v-if="status === 'verification-link-sent'"
                            class="mt-2 text-sm font-medium text-green-600"
                        >
                            A new verification link has been sent to your email
                            address.
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button
                            :disabled="processing"
                            data-test="update-profile-button"
                            >Save</Button
                        >

                        <Transition
                            enter-active-class="transition ease-in-out"
                            enter-from-class="opacity-0"
                            leave-active-class="transition ease-in-out"
                            leave-to-class="opacity-0"
                        >
                            <p
                                v-show="recentlySuccessful"
                                class="text-sm text-neutral-600"
                            >
                                Saved.
                            </p>
                        </Transition>
                    </div>
                </Form>
            </div>

            <DeleteUser />
        </SettingsLayout>
    </AppLayout>
</template>
