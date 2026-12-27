export default function AppLogo() {
    return (
        <>
            <img
                src="/muzitheek-logo.webp"
                alt=""
                width={32}
                height={32}
                className="size-8 shrink-0 object-contain group-data-[collapsible=icon]:m-0.5 group-data-[collapsible=icon]:size-7"
            />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="truncate leading-tight font-semibold">
                    Muzitheek
                </span>
                <span className="truncate text-xs leading-tight text-sidebar-foreground/70">
                    Soli Driehuis
                </span>
            </div>
        </>
    );
}
