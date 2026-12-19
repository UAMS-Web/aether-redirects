import { router } from '@statamic/cms/inertia';
import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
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

    it.each([
        ['approving', ['Approve'], 'Approved.'],
        ['rejecting', ['Reject', 'Confirm rejection'], 'Rejected.'],
    ])('reloads the page after %s, so the menu count follows', async (_action, buttons, message) => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        const $axios = { post: vi.fn().mockResolvedValue({ data: { message } }) };
        const wrapper = mount(Review, {
            props: { redirects: [row] },
            global: { config: { globalProperties: { __: (key) => key, $axios } } },
        });

        for (const label of buttons) {
            await wrapper.findAll('button').find((button) => button.text() === label).trigger('click');
        }

        await flushPromises();

        expect(reload).toHaveBeenCalledTimes(1);
        reload.mockRestore();
    });

    it('does not reload the page when a review is refused', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        const $axios = { post: vi.fn().mockRejectedValue(new Error('refused')) };
        const wrapper = mount(Review, {
            props: { redirects: [row] },
            global: { config: { globalProperties: { __: (key) => key, $axios } } },
        });

        await wrapper.findAll('button').find((button) => button.text() === 'Approve').trigger('click');
        await flushPromises();

        expect(reload).not.toHaveBeenCalled();
        reload.mockRestore();
    });

    it('puts the list in a card', () => {
        expect(mountPage([row]).find('[data-stub="Card"] li').exists()).toBe(true);
    });

    it('puts the empty message in a card, with no background of its own', () => {
        const message = mountPage([]).find('[data-stub="Card"] p');

        expect(message.text()).toBe('Nothing to review right now.');
        expect(message.classes().filter((name) => name.includes('bg-'))).toEqual([]);
    });

    it('marks each typed value with its parameter, alone or beside a picked option', () => {
        const wrapper = mountPage([
            {
                ...row,
                kind: 'tagged',
                choices: [
                    { name: 'utm_source', option: null, custom: 'Spring Push' },
                    { name: 'utm_medium', option: 'Feed', custom: 'Extra' },
                    { name: 'channel', option: 'Social', custom: null },
                ],
            },
        ]);
        const [alone, appended, picked] = wrapper.findAll('[data-choice]');

        expect(alone.text()).toBe('utm_source: typed "Spring Push" ·');
        expect(appended.text()).toBe('utm_medium: Feed + typed "Extra" ·');
        expect(picked.find('[data-typed]').exists()).toBe(false);
    });

    it('marks a typed value on a vanity request', () => {
        const tagged = { choices: [{ name: 'utm_source', option: null, custom: 'Spring Push' }], fields: {}, suppress_utm: false };

        expect(mountPage([{ ...row, tagged }]).find('[data-typed]').text()).toBe('typed "Spring Push"');
    });
});
