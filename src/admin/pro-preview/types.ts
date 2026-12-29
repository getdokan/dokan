import type { SettingsElement } from '@wedevs/plugin-ui';

export type PreviewVideo = {
    id: string;
    length: string;
    cover: string;
};

export type PreviewAnimation = {
    src: string;
    alt: string;
};

export type PayoutMethod = {
    name: string;
    logo: string;
    plan: string;
};

// What a row, card or popup shows. Sent by Catalog (PHP) with every preview.
export type PreviewFeature = {
    feature_id: string;
    title: string;
    description: string;
    plan: string;
    points: string[];
    list_title: string;
    methods: PayoutMethod[];
    image_url: string;
    picture: string;
    video: PreviewVideo | null;
    animation: PreviewAnimation | null;
    docs_url: string;
    upgrade_url: string;
    features_url: string;
};

export type PreviewElement = SettingsElement &
    PreviewFeature & {
        choices?: string[];
        preview_elements?: SettingsElement[];
    };

// A campaign icon: the feed names it, the plugin ships its shape and how it moves.
export type CampaignIconShape = {
    name: string;
    move: string;
    paths: string[];
};

export type Campaign = {
    label: string;
    note: string;
    show: 'hover' | 'always';
    icons: CampaignIconShape[];
    url: string;
};

export type ProPreviewConfig = {
    menuItems: Record< string, PreviewFeature >;
    campaign: Campaign | null;
    openItem: string;
};

declare global {
    interface Window {
        dokanProPreview?: ProPreviewConfig;
    }
}
