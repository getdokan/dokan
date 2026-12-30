import { memo } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import {
    FieldRenderer,
    SettingsProvider,
    useSettings,
    type SettingsElement,
} from '@wedevs/plugin-ui';
import Inert from './Inert';

// The card frame a section has on Dokan's own settings pages.
const Section = ( { section }: { section: SettingsElement } ) => {
    const label = section.label || section.title || '';

    return (
        <div className="rounded-sm border overflow-hidden border-border bg-card">
            { ( label || section.description ) && (
                <div className="px-5 pt-5 pb-3 flex justify-between items-start w-full text-left border-b border-border">
                    <div className="flex flex-col gap-1">
                        { label && (
                            <h3 className="text-lg font-semibold text-foreground">
                                { label }
                            </h3>
                        ) }
                        { section.description && (
                            <p className="text-sm text-muted-foreground">
                                { section.description }
                            </p>
                        ) }
                    </div>
                </div>
            ) }
            <div className="divide-y divide-border">
                { section.children?.map( ( field ) => (
                    <FieldRenderer key={ field.id } element={ field } />
                ) ) }
            </div>
        </div>
    );
};

const Sections = () => {
    const { schema } = useSettings();

    return (
        <>
            { ( schema[ 0 ]?.children || [] ).map( ( section ) => (
                <Section key={ section.id } section={ section } />
            ) ) }
        </>
    );
};

// The Pro page drawn with the real settings components. Its own provider keeps its values apart from the page being edited.
const PreviewBackground = ( { elements }: { elements: SettingsElement[] } ) => (
    <Inert className="dokan-pro-preview-background">
        <SettingsProvider
            schema={ elements }
            hookPrefix="dokan"
            applyFilters={ applyFilters }
            confirmOnLeave={ false }
        >
            <Sections />
        </SettingsProvider>
    </Inert>
);

// The page around it renders again on every hover; the drawing never changes.
export default memo( PreviewBackground );
