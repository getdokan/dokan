import type { Campaign, ProPreviewConfig } from './types';

const config: ProPreviewConfig = window.dokanProPreview || {
    menuItems: {},
    campaign: null,
    openItem: '',
};

// The running campaign, or null. It only adds text and an icon to the normal links and buttons.
export const campaign: Campaign | null = config.campaign || null;

// Rows show their link only on hover, with or without a campaign. A campaign can ask to show it always.
export const linkOnHover = campaign?.show !== 'always';

export const prefersReducedMotion = (): boolean =>
    window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

export default config;
