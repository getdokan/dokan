import type { SettingsElement } from '@wedevs/plugin-ui';

export type GatewayFieldConfig = {
    key: string;
    label: string;
    placeholder?: string;
    input?: 'text' | 'select' | 'textarea';
    options?: Array< { value: string; label: string } >;
    required?: boolean;
};

export type GatewayConfig = {
    id: string;
    title: string;
    logo?: string;
    fields?: GatewayFieldConfig[];
    image?: string;
    declaration?: string;
    note?: string;
    // For methods that connect on another page, such as Stripe Express.
    connect?: {
        url: string;
        label: string;
        description?: string;
        newTab?: boolean;
    };
};

export type VerificationMethod = {
    id: number;
    title: string;
    required: boolean;
    status: '' | 'pending' | 'approved' | 'rejected' | 'cancelled';
    requestId?: number;
    help?: string;
    document?: WizardAttachment | null;
};

export type WizardPayload = {
    // Add-ons can use their own step keys.
    step: 'intro' | 'store' | 'payment' | 'verification' | 'ready' | string;
    skipUrl?: string;
    // False removes the Skip button.
    skippable?: boolean;

    // intro
    logoUrl?: string;
    siteName?: string;
    message?: string;

    // ready
    viewSiteUrl?: string;
    dashboardUrl?: string;

    // store, payment, verification
    schema?: SettingsElement[];
    endpoint?: string;
};

export type WizardAttachment = {
    id: number;
    url: string;
    filename: string;
};

export type WizardStepKey = WizardPayload[ 'step' ];

export type WizardStepOrder = {
    key: WizardStepKey | string;
    // The step's `?step=` value in the URL.
    stepArg: string;
    // False for the intro, which has no number.
    numbered: boolean;
    centred: boolean;
    url: string;
};

export type WizardShell = {
    order: WizardStepOrder[];
    initialStep: WizardStepKey | string;
};

export type WizardBootstrap = {
    steps: Partial< Record< WizardStepKey, WizardPayload > >;
    shell?: WizardShell;
};

export const getWizardBootstrap = (): WizardBootstrap | undefined =>
    ( window as unknown as Record< string, unknown > ).dokanSetupWizard as
        | WizardBootstrap
        | undefined;
