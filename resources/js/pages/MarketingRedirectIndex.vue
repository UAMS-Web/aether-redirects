<script setup>
import { getCurrentInstance } from 'vue';
import { Head } from '@statamic/cms/inertia';
import { Header, Card, Icon, Heading, Description } from '@statamic/cms/ui';

/**
 * The Marketing Redirects landing page (UAMS-Web/aether-redirects#221).
 *
 * Lists a card for each screen the current user may open, as the Schema Templates page does. The
 * server decides which cards to send, so a card shows only to a user who may open its screen.
 */
defineProps({
    // [{ title, description, url, icon }]
    screens: { type: Array, default: () => [] },
});

const instance = getCurrentInstance().proxy;
const __ = (key) => instance.__(key);
</script>

<template>
    <Head :title="__('Marketing Redirects')" />

    <div class="max-w-4xl mx-auto" data-max-width-wrapper>
        <Header :title="__('Marketing Redirects')" icon="link" />

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <a v-for="screen in screens" :key="screen.url" :href="screen.url" class="block">
                <Card class="h-full">
                    <div class="flex items-start gap-3">
                        <Icon :name="screen.icon" class="mt-1 size-5 shrink-0" />
                        <div>
                            <Heading :text="screen.title" />
                            <Description :text="screen.description" />
                        </div>
                    </div>
                </Card>
            </a>
        </div>
    </div>
</template>
