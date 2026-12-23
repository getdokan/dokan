import { SimpleInput } from '@getdokan/dokan-ui';
import CustomField, { getValidationError } from './CustomField';

const NumberEdit = ( { data, field, onChange, validity }: any ) => (
    <CustomField field={ field } error={ getValidationError( validity ) }>
        <SimpleInput
            input={ {
                id: field.id,
                type: 'number',
                min: 0,
                placeholder: field.placeholder,
            } }
            value={ data[ field.id ] ?? '' }
            onChange={ ( e ) => {
                const { value } = e.target;
                onChange( {
                    [ field.id ]: value === '' ? '' : Number( value ),
                } );
            } }
        />
    </CustomField>
);

export default NumberEdit;
