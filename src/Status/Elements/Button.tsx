import { StatusElement } from '../Status';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const Button = ( { element }: { element: StatusElement } ) => {
    const [ isClicked, setIsClicked ] = useState( false );
    const onClick = () => {
        setIsClicked( true );

        const method = element.request || 'GET';

        // A GET request sends its payload as query args; it cannot carry a body.
        const args =
            'GET' === method
                ? {
                      path: addQueryArgs( element.endpoint, element.payload ),
                      method,
                  }
                : { path: element.endpoint, method, data: element.payload };

        apiFetch( args ).finally( () => setIsClicked( false ) );
    };
    return (
        <div className="status-button-wrapper">
            <button
                data-hook={ element.id }
                onClick={ onClick }
                disabled={ isClicked }
                type="button"
                className="inline-flex items-center
                            gap-1.5
                            rounded-[5px]
                            bg-[#7047EB]
                            px-4 py-1.5
                            text-sm
                            font-medium
                            leading-5
                            text-white
                            hover:bg-[#633dd4]
                            focus-visible:outline-none"
            >
                { element.title }
            </button>
        </div>
    );
};
export default Button;
