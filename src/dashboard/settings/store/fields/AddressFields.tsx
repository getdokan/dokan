import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
import {
    useSettings,
    Input,
    SmartSelect,
    type SettingsElement,
} from '@wedevs/plugin-ui';
import { RequiredBadge, fieldKeyOf, useCountries } from './shared';

type AddressValue = {
    street_1: string;
    street_2: string;
    city: string;
    zip: string;
    country: string;
    state: string;
};

const EMPTY_ADDRESS: AddressValue = {
    street_1: '',
    street_2: '',
    city: '',
    zip: '',
    country: '',
    state: '',
};

const TEXT_PARTS: Array< {
    part: keyof AddressValue;
    label: string;
    placeholder: string;
} > = [
    {
        part: 'street_1',
        label: __( 'Street', 'dokan-lite' ),
        placeholder: __( 'Street address', 'dokan-lite' ),
    },
    {
        part: 'street_2',
        label: __( 'Street 2', 'dokan-lite' ),
        placeholder: __(
            'Apartment, suite, unit etc. (optional)',
            'dokan-lite'
        ),
    },
    {
        part: 'city',
        label: __( 'City', 'dokan-lite' ),
        placeholder: __( 'Town / City', 'dokan-lite' ),
    },
    {
        part: 'zip',
        label: __( 'Post/ZIP Code', 'dokan-lite' ),
        placeholder: __( 'Postcode / Zip', 'dokan-lite' ),
    },
];

const smartSelectClass = 'w-full bg-white font-normal text-gray-900';

const DEFAULT_PART_ORDER: Array< keyof AddressValue > = [
    'street_1',
    'street_2',
    'city',
    'zip',
    'country',
    'state',
];

// `vendor_address` variant — the six legacy address subkeys with a WC-backed
// country → state cascade (falls back to free text when the country list is
// unavailable or the selected country has no registered states).
const AddressFields = ( { element }: { element: SettingsElement } ) => {
    const { updateValue } = useSettings();
    const fieldKey = fieldKeyOf( element );
    // Only the setup wizard sends these options.
    const requiredParts: Array< keyof AddressValue > = Array.isArray(
        element.required_parts
    )
        ? ( element.required_parts as Array< keyof AddressValue > )
        : [];
    const statelessCountries: string[] = Array.isArray(
        element.stateless_countries
    )
        ? ( element.stateless_countries as string[] )
        : [];
    const allowedCountries = element.allowed_countries as string[] | undefined;
    const value: AddressValue = {
        ...EMPTY_ADDRESS,
        ...( ( element.value as Partial< AddressValue > ) || {} ),
    };
    const countries = useCountries();

    const update = ( part: keyof AddressValue, partValue: string ) => {
        const next: AddressValue = { ...value, [ part ]: partValue };

        // A country change invalidates the previously selected state.
        if ( 'country' === part ) {
            next.state = '';
        }

        updateValue( fieldKey, next );
    };

    // Memoized because the field renders on every key press.
    const countryOptions = useMemo(
        () =>
            countries
                .filter(
                    ( country ) =>
                        ! allowedCountries ||
                        allowedCountries.includes( country.code )
                )
                .map( ( country ) => ( {
                    value: country.code,
                    label: country.name,
                } ) ),
        [ countries, allowedCountries ]
    );
    const selectedCountry = useMemo(
        () => countries.find( ( country ) => country.code === value.country ),
        [ countries, value.country ]
    );
    const stateOptions = useMemo(
        () =>
            ( selectedCountry?.states || [] ).map( ( state ) => ( {
                value: state.code,
                label: state.name,
            } ) ),
        [ selectedCountry ]
    );

    // Same rule as SetupWizardSchema::validate_address().
    const stateIsRequired =
        !! value.country && ! statelessCountries.includes( value.country );

    const isRequired = ( part: keyof AddressValue ) =>
        requiredParts.includes( part ) &&
        ( 'state' !== part || stateIsRequired );

    // The marketplace may have stopped selling to the saved country.
    const countryNotAllowed =
        !! value.country &&
        !! allowedCountries &&
        ! allowedCountries.includes( value.country );
    // The server returns one error for the whole address, so find the parts it is about.
    const missingParts = requiredParts.filter(
        ( part ) =>
            isRequired( part ) &&
            ( ! value[ part ] || ( 'country' === part && countryNotAllowed ) )
    );

    const partLabel = ( label: string, part: keyof AddressValue ) => (
        <span className="flex items-center gap-1">
            { label }
            { isRequired( part ) && <RequiredBadge /> }
        </span>
    );

    const partError = ( part: keyof AddressValue ) =>
        !! element.validationError && missingParts.includes( part ) ? (
            <span className="text-xs font-normal text-red-500" role="alert">
                { __( 'This field is required', 'dokan-lite' ) }
            </span>
        ) : null;

    const declaredOrder = Array.isArray( element.part_order )
        ? ( element.part_order as Array< keyof AddressValue > ).filter(
              ( part ) => DEFAULT_PART_ORDER.includes( part )
          )
        : [];
    const partOrder = declaredOrder.length ? declaredOrder : DEFAULT_PART_ORDER;

    const renderTextPart = ( part: keyof AddressValue ) => {
        const config = TEXT_PARTS.find( ( entry ) => entry.part === part );

        if ( ! config ) {
            return null;
        }

        return (
            <label
                key={ part }
                htmlFor={ `${ fieldKey }-${ part }` }
                className="flex flex-col gap-1.5 text-sm font-medium text-gray-700"
            >
                { partLabel( config.label, part ) }
                <Input
                    id={ `${ fieldKey }-${ part }` }
                    placeholder={ config.placeholder }
                    value={ value[ part ] }
                    onChange={ ( event ) => update( part, event.target.value ) }
                />
                { partError( part ) }
            </label>
        );
    };

    // Falls back to a text input when there are no options.
    const renderSelectPart = (
        part: 'country' | 'state',
        options: Array< { value: string; label: string } >,
        labels: {
            title: string;
            placeholder: string;
            searchPlaceholder: string;
            emptyMessage: string;
            fallbackPlaceholder: string;
        }
    ) => (
        <div
            key={ part }
            data-testid={ `dokan-address-${ part }` }
            className="flex flex-col gap-1.5 text-sm font-medium text-gray-700"
        >
            { partLabel( labels.title, part ) }
            { options.length ? (
                <SmartSelect
                    options={ options }
                    value={
                        'country' === part && countryNotAllowed
                            ? ''
                            : value[ part ]
                    }
                    onValueChange={ ( selected: string ) =>
                        update( part, selected )
                    }
                    placeholder={ labels.placeholder }
                    searchPlaceholder={ labels.searchPlaceholder }
                    emptyMessage={ labels.emptyMessage }
                    showClear
                    className={ smartSelectClass }
                />
            ) : (
                <Input
                    id={ `${ fieldKey }-${ part }` }
                    placeholder={ labels.fallbackPlaceholder }
                    value={ value[ part ] }
                    onChange={ ( event ) => update( part, event.target.value ) }
                />
            ) }
            { partError( part ) }
        </div>
    );

    const renderCountry = () =>
        renderSelectPart( 'country', countryOptions, {
            title: __( 'Country', 'dokan-lite' ),
            placeholder: __( 'Select a country', 'dokan-lite' ),
            searchPlaceholder: __( 'Search country', 'dokan-lite' ),
            emptyMessage: __( 'No countries found.', 'dokan-lite' ),
            fallbackPlaceholder: __( 'Country code', 'dokan-lite' ),
        } );

    const renderState = () =>
        renderSelectPart( 'state', stateOptions, {
            title: __( 'State', 'dokan-lite' ),
            placeholder: __( 'Select a state', 'dokan-lite' ),
            searchPlaceholder: __( 'Search state', 'dokan-lite' ),
            emptyMessage: __( 'No states found.', 'dokan-lite' ),
            fallbackPlaceholder: __( 'State', 'dokan-lite' ),
        } );

    const gridClass =
        1 === element.part_columns
            ? 'grid grid-cols-1 gap-4'
            : 'grid grid-cols-1 gap-3 sm:grid-cols-2';

    return (
        <div className="dokan-vendor-address-field flex w-full flex-col gap-3 p-4">
            <div className={ gridClass }>
                { partOrder.map( ( part ) => {
                    if ( 'country' === part ) {
                        return renderCountry();
                    }
                    if ( 'state' === part ) {
                        return renderState();
                    }
                    return renderTextPart( part );
                } ) }
            </div>

            { element.validationError && ! missingParts.length && (
                <p
                    className="m-0 text-sm whitespace-pre-line text-red-500"
                    role="alert"
                >
                    { decodeEntities( element.validationError ) }
                </p>
            ) }
        </div>
    );
};

export default AddressFields;
