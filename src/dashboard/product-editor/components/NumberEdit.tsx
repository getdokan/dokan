// eslint-disable-next-line
import { __experimentalNumberControl as NumberControl } from '@wordpress/components';
import CustomField, { getValidationError } from './CustomField';

const NumberEdit = ( { data, field, onChange, validity }: any ) => (
    <CustomField field={ field } error={ getValidationError( validity ) }>
        <NumberControl
            __next40pxDefaultSize
            hideLabelFromVision
            label={ field.rawLabel }
            id={ field.id }
            min={ 0 }
            placeholder={ field.placeholder }
            value={ data[ field.id ] ?? '' }
            onChange={ ( value = '' ) =>
                onChange( {
                    [ field.id ]: value === '' ? '' : Number( value ),
                } )
            }
        />
    </CustomField>
);

export default NumberEdit;
