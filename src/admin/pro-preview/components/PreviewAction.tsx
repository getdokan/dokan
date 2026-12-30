import { Button, type SettingsElement } from '@wedevs/plugin-ui';

// A settings row whose control is a button, laid out like the rows around it in a preview background.
const PreviewAction = ( { element }: { element: SettingsElement } ) => (
    <div
        className="grid grid-cols-12 gap-2 items-center w-full p-4"
        id={ element.id }
    >
        <div className="sm:col-span-8 col-span-12">
            <div className="flex flex-col gap-1 w-full">
                <span className="text-sm font-semibold text-foreground">
                    { element.title }
                </span>
                { element.description && (
                    <div className="text-xs leading-relaxed text-muted-foreground">
                        { element.description }
                    </div>
                ) }
            </div>
        </div>
        <div className="sm:col-span-4 col-span-12 flex sm:justify-end">
            <Button variant="outline">{ element.button_label }</Button>
        </div>
    </div>
);

export default PreviewAction;
