import { Eye } from 'lucide-react';
import {
    RadioCard,
    RadioGroup,
    RadioGroupItem,
    type SettingsElement,
} from '@wedevs/plugin-ui';

type Palette = { title: string; colors: string[] };

// The first swatch is the widest, as on the Color Customizer page of Dokan Pro.
const SWATCH_WEIGHTS = [ 3, 1, 1, 1.25 ];

// A still copy of Dokan Pro's Color Customizer: the palette type, the ready palettes and the dashboard they color.
const ColorCustomizerPreview = ( {
    element,
}: {
    element: SettingsElement;
} ) => {
    const palettes: Palette[] = element.palettes || [];
    const selected = palettes[ 0 ]?.title || '';

    return (
        <div className="dokan-pro-preview-colors" id={ element.id }>
            <RadioGroup
                value="template"
                className="dokan-pro-preview-colors-types"
            >
                <RadioCard
                    value="template"
                    label={ element.template_label }
                    description={ element.template_text }
                />
                <RadioCard
                    value="custom"
                    label={ element.custom_label }
                    description={ element.custom_text }
                />
            </RadioGroup>

            <div className="dokan-pro-preview-colors-body">
                <RadioGroup
                    value={ selected }
                    className="dokan-pro-preview-colors-palettes"
                >
                    { palettes.map( ( palette ) => (
                        // eslint-disable-next-line jsx-a11y/label-has-associated-control -- wraps the RadioGroupItem control
                        <label
                            key={ palette.title }
                            className={
                                'dokan-pro-preview-colors-palette' +
                                ( palette.title === selected
                                    ? ' is-selected'
                                    : '' )
                            }
                        >
                            <span className="dokan-pro-preview-colors-name">
                                <RadioGroupItem value={ palette.title } />
                                <span>{ palette.title }</span>
                            </span>
                            <span className="dokan-pro-preview-colors-swatches">
                                { palette.colors.map( ( color, index ) => (
                                    <span
                                        key={ index }
                                        style={ {
                                            flexGrow:
                                                SWATCH_WEIGHTS[ index ] ?? 1,
                                            flexBasis: 0,
                                            backgroundColor: color,
                                        } }
                                    />
                                ) ) }
                            </span>
                        </label>
                    ) ) }
                </RadioGroup>

                <div className="dokan-pro-preview-colors-dashboard">
                    <div className="dokan-pro-preview-colors-pill">
                        <Eye size={ 16 } color="#828282" />
                        <span>{ element.preview_label }</span>
                    </div>
                    <img src={ element.dashboard_mock_url } alt="" />
                </div>
            </div>
        </div>
    );
};

export default ColorCustomizerPreview;
