export type CJStatus = {
    can_use: boolean;
    blocked_reason: string;
    message: string;
    accepted_terms: boolean;
    available: boolean;
    default_markup: number;
    terms: string[];
    warehouses: Record< string, string >;
    currency: string;
    variable: boolean;
    categories: { id: number; name: string }[];
    alerts: CJAlert[];
    awaiting: { number: string; url: string }[];
    restorable: number;
};

export type CJAlert = {
    type: string;
    product_id: number;
    message: string;
    created_at: number;
    product_name: string;
    edit_url: string;
};

export type CJSearchItem = {
    pid: string;
    name: string;
    sku: string;
    image: string;
    cost: number;
    // Suggested price from the markup and what the vendor keeps at it, before picking a category.
    sell_at: number;
    keeps: number;
    inventory: number;
    delivery_cycle: string;
};

export type CJSearchResult = {
    items: CJSearchItem[];
    total: number;
    pages: number;
};

export type CJVariant = {
    vid: string;
    sku: string;
    name: string;
    key: string;
    image: string;
    cost: number;
    weight_g: number;
    stock: Record< string, number >;
    imported_product_id: number;
};

export type CJProduct = {
    pid: string;
    name: string;
    sku: string;
    image: string;
    images: string[];
    description: string;
    option_name: string;
    on_sale: boolean;
    blocked?: boolean;
    variants: CJVariant[];
};
