import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import Review from '../../resources/js/pages/MarketingRedirectReview.vue';

const row = { id: 'one', kind: 'redirect', host: 'uams.info', source: '/a', destination: 'https://uams.edu/a', can_review: true };

const mountPage = (redirects) =>
    mount(Review, {
        props: { redirects },
        global: { config: { globalProperties: { __: (key) => key } } },
    });

const stubProps = (wrapper, name) => JSON.parse(wrapper.find(`[data-stub="${name}"]`).attributes('data-props'));

describe('MarketingRedirectReview', () => {
    it('gives the panel a heading and a subheading with the pending count', () => {
        expect(stubProps(mountPage([row]), 'Panel')).toMatchObject({
            heading: 'Pending requests',
            subheading: '1 redirect awaiting approval. A redirect does not serve until it is approved.',
        });
    });

    it('puts the list in a card', () => {
        expect(mountPage([row]).find('[data-stub="Card"] li').exists()).toBe(true);
    });

    it('puts the empty message in a card, with no background of its own', () => {
        const message = mountPage([]).find('[data-stub="Card"] p');

        expect(message.text()).toBe('Nothing to review right now.');
        expect(message.classes().filter((name) => name.includes('bg-'))).toEqual([]);
    });
});
