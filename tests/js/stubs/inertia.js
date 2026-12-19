// Stand-in for `@statamic/cms/inertia`, which the page tests cannot load.
export const Head = { render: () => null };
export const router = { reload: () => {} };
