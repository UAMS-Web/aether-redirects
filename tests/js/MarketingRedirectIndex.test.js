import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import Index from '../../resources/js/pages/MarketingRedirectIndex.vue';

const screens = [
    { title: 'Request a redirect', description: 'Request one.', url: '/cp/redirects/marketing', icon: 'share-link' },
    { title: 'Review Redirects', description: 'Approve or reject.', url: '/cp/redirects/marketing/review', icon: 'checkbox' },
];

const mountPage = (props) =>
    mount(Index, {
        props,
        global: { config: { globalProperties: { __: (key) => key } } },
    });

describe('MarketingRedirectIndex', () => {
    it('links one card to each screen it is given, in order', () => {
        const wrapper = mountPage({ screens });

        expect(wrapper.findAll('a').map((link) => link.attributes('href'))).toEqual([
            '/cp/redirects/marketing',
            '/cp/redirects/marketing/review',
        ]);
    });

    it('names the icon of each card', () => {
        const wrapper = mountPage({ screens });
        const icons = wrapper.findAll('[data-stub="Icon"]').map((icon) => JSON.parse(icon.attributes('data-props')).name);

        expect(icons).toEqual(['share-link', 'checkbox']);
    });

    it('shows no card when it is given no screens', () => {
        expect(mountPage({ screens: [] }).findAll('a')).toHaveLength(0);
    });
});
