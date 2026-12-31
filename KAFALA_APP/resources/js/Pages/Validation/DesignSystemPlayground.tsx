import MirageFullCatalog from '@mirage/src/App';

export interface DesignSystemPlaygroundProps {
    appName: string;
    laravelVersion: string;
    phpVersion: string;
}

export default function DesignSystemPlayground({
    appName,
    laravelVersion,
    phpVersion,
}: DesignSystemPlaygroundProps) {
    return (
        <div className="min-h-screen flex flex-col">
            <div className="border-b border-border bg-card/60 px-4 py-2 text-xs text-muted-foreground flex flex-wrap items-center justify-between gap-2">
                <span className="font-bold text-foreground">{appName} — عرض كامل لمكونات MIRAGE داخل Laravel + Inertia</span>
                <span className="font-numeral" dir="ltr">
                    Laravel {laravelVersion} · PHP {phpVersion}
                </span>
            </div>
            <div className="flex-1">
                <MirageFullCatalog />
            </div>
        </div>
    );
}
