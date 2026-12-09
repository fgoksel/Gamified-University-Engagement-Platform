<script setup>
import { CalendarCheck, QrCode, Trophy } from "@lucide/vue";
import AppLogo from "../Components/AppLogo.vue";
import LanguageSwitch from "../Components/LanguageSwitch.vue";

defineProps({
    title: { type: String, default: "" },
    description: { type: String, default: "" },
    // The login page is also the front door (Sprint 5, U23): what students get, beside the form.
    welcome: { type: Boolean, default: false },
});
</script>

<template>
    <div
        class="flex min-h-screen flex-col items-center justify-center bg-canvas px-4 py-10 text-fg"
    >
        <header
            class="mb-6 flex w-full items-center justify-between gap-4"
            :class="welcome ? 'max-w-4xl' : 'max-w-sm'"
        >
            <AppLogo />
            <LanguageSwitch />
        </header>

        <div
            class="grid w-full items-center gap-8"
            :class="
                welcome
                    ? 'max-w-4xl lg:grid-cols-[minmax(0,1fr)_24rem]'
                    : 'max-w-sm'
            "
        >
            <section
                v-if="welcome"
                class="order-2 lg:order-1"
                aria-labelledby="welcome-title"
            >
                <h2
                    id="welcome-title"
                    class="text-2xl font-bold tracking-tight text-balance sm:text-3xl"
                >
                    {{ $t("auth.welcome.title") }}
                </h2>
                <ul class="mt-6 space-y-5">
                    <li class="flex gap-4">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-card bg-info-soft text-link"
                            aria-hidden="true"
                        >
                            <CalendarCheck
                                class="size-6"
                                :stroke-width="1.75"
                            />
                        </span>
                        <span>
                            <span class="block font-semibold">{{
                                $t("auth.welcome.find_title")
                            }}</span>
                            <span class="block text-sm text-fg-muted">{{
                                $t("auth.welcome.find_text")
                            }}</span>
                        </span>
                    </li>
                    <li class="flex gap-4">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-card bg-success-soft text-success-fg"
                            aria-hidden="true"
                        >
                            <QrCode class="size-6" :stroke-width="1.75" />
                        </span>
                        <span>
                            <span class="block font-semibold">{{
                                $t("auth.welcome.scan_title")
                            }}</span>
                            <span class="block text-sm text-fg-muted">{{
                                $t("auth.welcome.scan_text")
                            }}</span>
                        </span>
                    </li>
                    <li class="flex gap-4">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-card bg-medal-gold-soft text-medal-gold-fg"
                            aria-hidden="true"
                        >
                            <Trophy class="size-6" :stroke-width="1.75" />
                        </span>
                        <span>
                            <span class="block font-semibold">{{
                                $t("auth.welcome.climb_title")
                            }}</span>
                            <span class="block text-sm text-fg-muted">{{
                                $t("auth.welcome.climb_text")
                            }}</span>
                        </span>
                    </li>
                </ul>
            </section>

            <main
                class="order-1 w-full rounded-card border border-line bg-surface p-6 shadow-card sm:p-8 lg:order-2"
            >
                <h1 v-if="title" class="text-xl font-semibold tracking-tight">
                    {{ title }}
                </h1>
                <p v-if="description" class="mt-1 text-sm text-fg-muted">
                    {{ description }}
                </p>

                <div :class="title || description ? 'mt-6' : ''">
                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
