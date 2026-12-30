import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
    Button,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@wedevs/plugin-ui';
import { CampaignNote, getOpenedIcon, UpgradeButton } from '../campaign';
import type { PreviewFeature } from '../types';
import { CheckList, DocsLink, PlanLine } from './Icons';
import PreviewMedia from './PreviewMedia';

type Props = {
    feature: PreviewFeature;
    open: boolean;
    onOpenChange: ( open: boolean ) => void;
};

// The popup every row, greyed setting and menu item opens. It only shows what it is given.
const PreviewDialog = ( { feature, open, onOpenChange }: Props ) => {
    const { methods, points } = feature;
    const cancel = useRef< HTMLButtonElement >( null );

    return (
        <Dialog open={ open } onOpenChange={ onOpenChange }>
            <DialogContent
                className="dokan-pro-preview-dialog"
                // Without a video the first control is the docs link, so focus starts on the buttons instead.
                initialFocus={ feature.video ? undefined : cancel }
            >
                <PreviewMedia feature={ feature } />
                <DialogHeader>
                    <div className="dokan-pro-preview-heading">
                        <DialogTitle>{ feature.title }</DialogTitle>
                        <DocsLink
                            url={ feature.docs_url }
                            title={ feature.title }
                        />
                    </div>
                    <DialogDescription>
                        { feature.description }
                    </DialogDescription>
                </DialogHeader>
                { points.length > 0 && (
                    <div>
                        <p className="dokan-pro-preview-list-title">
                            { feature.list_title ||
                                __( 'What you can set', 'dokan-lite' ) }
                        </p>
                        <CheckList items={ points } />
                    </div>
                ) }
                { methods.length > 0 && (
                    <div>
                        <p className="dokan-pro-preview-list-title">
                            { __( 'Works with', 'dokan-lite' ) }
                        </p>
                        <ul className="dokan-pro-preview-works-with">
                            { methods.map( ( method, index ) => (
                                <li
                                    key={ method.name }
                                    style={ {
                                        animationDelay: `${
                                            200 + index * 120
                                        }ms`,
                                    } }
                                >
                                    <img src={ method.logo } alt="" />
                                    { method.name }
                                    <span>{ method.plan }</span>
                                </li>
                            ) ) }
                        </ul>
                    </div>
                ) }
                <PlanLine plan={ feature.plan } />
                <DialogFooter>
                    <Button
                        ref={ cancel }
                        variant="outline"
                        onClick={ () => onOpenChange( false ) }
                    >
                        { __( 'Not now', 'dokan-lite' ) }
                    </Button>
                    <UpgradeButton
                        url={ feature.upgrade_url }
                        start={ getOpenedIcon() }
                    />
                </DialogFooter>
                <CampaignNote />
            </DialogContent>
        </Dialog>
    );
};

export default PreviewDialog;
