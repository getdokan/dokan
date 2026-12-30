type Props = {
    className?: string;
    children: React.ReactNode;
};

// React 18 drops a boolean `inert` prop, so the attribute is set on the node itself.
const setInert = ( node: HTMLDivElement | null ): void => {
    node?.setAttribute( 'inert', '' );
};

// Display only: nothing inside can be clicked, focused or read by a screen reader.
const Inert = ( { className, children }: Props ) => (
    <div ref={ setInert } className={ className } aria-hidden>
        { children }
    </div>
);

export default Inert;
