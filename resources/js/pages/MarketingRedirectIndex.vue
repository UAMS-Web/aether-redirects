<script setup>
import { getCurrentInstance } from 'vue';
import { Head } from '@statamic/cms/inertia';
import { Header, CardPanel, Icon, Heading, Subheading } from '@statamic/cms/ui';

/**
 * The Marketing Redirects landing page (UAMS-Web/aether-redirects#221).
 *
 * Lists each screen the current user may open in one panel, laid out as Statamic's utilities index
 * is. The server decides which screens to send, so a screen shows only to a user who may open it.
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

    <div class="max-w-page mx-auto" data-max-width-wrapper>
        <Header :title="__('Marketing Redirects')" icon="link" />

        <CardPanel>
            <div class="flex flex-wrap starting-style-transition-children">
                <a
                    v-for="screen in screens"
                    :key="screen.url"
                    :href="screen.url"
                    class="group w-full items-start rounded-md border border-transparent px-2 py-3 lg:p-4 hover:bg-gray-100 dark:hover:bg-gray-800 md:flex lg:w-1/2"
                >
                    <Icon :name="screen.icon" class="size-6 text-gray-400 mt-1 mb-2 me-4" />
                    <div class="flex-1 md:me-6">
                        <Heading size="lg" :text="screen.title" />
                        <Subheading>{{ screen.description }}</Subheading>
                    </div>
                </a>
            </div>
        </CardPanel>
    </div>
</template>
