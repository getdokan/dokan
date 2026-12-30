import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { prefersReducedMotion } from '../config';
import type { PreviewAnimation, PreviewFeature, PreviewVideo } from '../types';

// One round of an animation, with a rest on the last frame.
const LOOP = 7000;

// The YouTube player loads only after someone presses play. Until then only the cover image from YouTube shows.
const Video = ( { video, title }: { video: PreviewVideo; title: string } ) => {
    const [ playing, setPlaying ] = useState( false );

    if ( playing ) {
        return (
            <iframe
                className="dokan-pro-preview-video"
                src={ `https://www.youtube-nocookie.com/embed/${ video.id }?autoplay=1&rel=0` }
                title={ title }
                allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                allowFullScreen
                referrerPolicy="strict-origin-when-cross-origin"
                ref={ ( node ) => node?.focus() }
            />
        );
    }

    return (
        <button
            type="button"
            className="dokan-pro-preview-video"
            aria-label={ sprintf(
                /* translators: 1: feature name, 2: video length */
                __( 'Play video: %1$s (%2$s)', 'dokan-lite' ),
                title,
                video.length
            ) }
            onClick={ () => setPlaying( true ) }
        >
            <img src={ video.cover } alt="" />
            <span className="dokan-pro-preview-play" aria-hidden>
                <svg viewBox="0 0 24 24" fill="currentColor">
                    <path d="M8 5v14l11-7z" />
                </svg>
            </span>
            <span className="dokan-pro-preview-length" aria-hidden>
                { video.length }
            </span>
        </button>
    );
};

// The file loads once. Each round shows it under a new local address, which makes the browser play it from the start.
const Animation = ( { animation }: { animation: PreviewAnimation } ) => {
    const [ src, setSrc ] = useState(
        () => animation.src + '?run=' + Date.now()
    );
    const ref = useRef< HTMLDivElement >( null );

    useEffect( () => {
        if ( prefersReducedMotion() ) {
            return undefined;
        }

        let file: Blob | null = null;
        let url = '';
        window
            .fetch( animation.src )
            .then( ( response ) => ( response.ok ? response.blob() : null ) )
            .then( ( blob ) => {
                file = blob;
            } )
            .catch( () => undefined );

        const timer = window.setInterval( () => {
            const visible = ref.current?.checkVisibility?.( {
                opacityProperty: true,
            } );
            if ( ! file || document.hidden || ! visible ) {
                return;
            }
            const old = url;
            url = URL.createObjectURL( file );
            setSrc( url );
            window.setTimeout( () => old && URL.revokeObjectURL( old ), 1000 );
        }, LOOP );

        return () => {
            window.clearInterval( timer );
            if ( url ) {
                URL.revokeObjectURL( url );
            }
        };
    }, [ animation.src ] );

    return (
        <div className="dokan-pro-preview-animation" ref={ ref }>
            <img src={ src } alt={ animation.alt } />
        </div>
    );
};

type Props = {
    feature: Pick<
        PreviewFeature,
        'title' | 'video' | 'animation' | 'picture'
    >;
    // Changing it restarts the animation, for a card that only shows on hover.
    restartKey?: number;
};

export const hasMedia = ( feature: Props[ 'feature' ] ): boolean =>
    Boolean( feature.video || feature.animation || feature.picture );

// A video, animation or picture inside the frame with the moving light.
const PreviewMedia = ( { feature, restartKey }: Props ) => {
    if ( ! hasMedia( feature ) ) {
        return null;
    }

    return (
        <div className="dokan-pro-preview-media">
            { feature.video && (
                <Video video={ feature.video } title={ feature.title } />
            ) }
            { ! feature.video && feature.animation && (
                <Animation key={ restartKey } animation={ feature.animation } />
            ) }
            { ! feature.video && ! feature.animation && feature.picture && (
                <img
                    className="dokan-pro-preview-picture"
                    src={ feature.picture }
                    alt=""
                />
            ) }
        </div>
    );
};

export default PreviewMedia;
