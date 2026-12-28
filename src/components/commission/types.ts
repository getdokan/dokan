export interface Category {
    term_id: string | number;
    name: string;
    parent_id: string | number;
    parents: number[];
    children: Category[];
}

export interface CommissionValues {
    all?: {
        percentage: string;
        flat: string;
    };
    items?: {
        [ categoryId: string ]: {
            percentage: string;
            flat: string;
        };
    };
}

export interface SettingsProps {
    element: any;
    onValueChange: ( value: any ) => void;
}

export interface SettingsElement {
    hook_key: string;
    children?: SettingsElement[];
    display?: boolean;
    value?: any;
    categories?: { [ key: string ]: Category };
}

export interface CommissionInputsProps {
    categoryId: string | number;
    isAllCategory?: boolean;
    highlightEmpty?: boolean;
    onCommissionChange: (
        value: string,
        type: 'percentage' | 'flat',
        categoryId: string | number,
        shouldDebounce?: boolean
    ) => void;
    onAllCategoryChange: (
        value: string,
        type: 'percentage' | 'flat',
        shouldDebounce?: boolean
    ) => void;
    onBlur: (
        value: string,
        type: 'percentage' | 'flat',
        categoryId: string | number,
        isAllCategory?: boolean
    ) => void;
    getCommissionValue: (
        type: 'percentage' | 'flat',
        categoryId: string | number
    ) => string;
    formatValue: ( value: string ) => string;
    currency: {
        symbol: string;
        thousand: string;
        decimal: string;
        precision: number;
    };
}

export interface CategoryRowProps {
    category: Category;
    level?: number;
    isExpanded: boolean;
    hasChildren: boolean;
    onToggle: ( id: string | number ) => void;
    commissionInputsProps: CommissionInputsProps;
    /** Extra classes for the row container (e.g. the settings table's `last:border-b-0`). */
    className?: string;
}

export interface CategoryBasedCommissionProps {
    // Core data
    categories: { [ key: string ]: Category };
    commissionValues: CommissionValues;

    // Configuration
    currency: {
        symbol: string;
        thousand: string;
        decimal: string;
        precision: number;
    };
    resetSubCategoryValue?: boolean;

    // Callbacks
    onCommissionChange: ( updatedCommission: CommissionValues ) => void;

    // Display options
    display?: boolean;
    debounceDelay?: number;
    validationError?: string;

    // Context-specific presentation: consumers push classes; the vendor editor passes none.
    /** Extra classes for the column header (e.g. the settings table's top border). */
    headerClassName?: string;
    /** Extra classes for each category row (e.g. the settings table's `last:border-b-0`). */
    rowClassName?: string;
    /** Open the category list on load when a category already has a custom amount. */
    autoExpandCustomized?: boolean;
}

export interface FixedCommissionInputValues {
    admin_percentage: string | number;
    additional_fee: string | number;
}

export interface CombineInputProps {
    // Core data
    values: FixedCommissionInputValues;

    // Configuration
    currency: {
        symbol: string;
        thousand: string;
        decimal: string;
        precision: number;
    };

    // Display content
    title?: string;
    description?: string;
    hookKey?: string;
    isAutomated?: boolean;

    // Callbacks
    onValueChange: ( updatedValues: FixedCommissionInputValues ) => void;

    // Display options
    display?: boolean;
    debounceDelay?: number;
    validationError?: string;
    /** Pass a percentage outside 0-100 on instead of blanking it; set it when `validationError` reports the range. */
    keepOutOfRange?: boolean;
}
