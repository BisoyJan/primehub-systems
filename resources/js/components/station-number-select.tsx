import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import { Check, ChevronsUpDown } from 'lucide-react';
import { useMemo, useState } from 'react';

export interface StationOption {
    site_id: number;
    station_number: string;
    /** Omit where empty stations are listed anyway; false shows a "No PC" tag. */
    has_pc?: boolean;
}

interface StationNumberSelectProps {
    stations: StationOption[];
    /** Station numbers repeat across sites, so a site must be chosen first. */
    siteId: string | null;
    value: string;
    onChange: (stationNumber: string) => void;
    placeholder?: string;
    className?: string;
}

export function StationNumberSelect({
    stations,
    siteId,
    value,
    onChange,
    placeholder = 'Station',
    className,
}: StationNumberSelectProps) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const isDisabled = siteId === null;

    const siteStations = useMemo(() => {
        if (siteId === null) return [];

        // Keyed by station number to drop duplicates while keeping backend order
        const hasPcByNumber = new Map<string, boolean>();
        for (const station of stations) {
            if (String(station.site_id) !== siteId) continue;
            hasPcByNumber.set(
                station.station_number,
                (hasPcByNumber.get(station.station_number) ?? false) ||
                    station.has_pc !== false,
            );
        }

        return [...hasPcByNumber].map(([stationNumber, hasPc]) => ({
            stationNumber,
            hasPc,
        }));
    }, [stations, siteId]);

    // Exact match first, then prefix matches, then anything containing the query
    const filteredStations = useMemo(() => {
        const search = query.trim().toLowerCase();
        if (!search) return siteStations;

        const rank = (stationNumber: string) => {
            const normalized = stationNumber.toLowerCase();
            if (normalized === search) return 0;
            return normalized.startsWith(search) ? 1 : 2;
        };

        return siteStations
            .filter(({ stationNumber }) =>
                stationNumber.toLowerCase().includes(search),
            )
            .sort((a, b) => rank(a.stationNumber) - rank(b.stationNumber));
    }, [siteStations, query]);

    const handleOpenChange = (nextOpen: boolean) => {
        setOpen(nextOpen);
        if (!nextOpen) setQuery('');
    };

    const handleSelect = (stationNumber: string) => {
        onChange(stationNumber);
        handleOpenChange(false);
    };

    return (
        <div
            className={className}
            title={isDisabled ? 'Select a site first' : undefined}
        >
            <Popover open={open} onOpenChange={handleOpenChange}>
                <PopoverTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        role="combobox"
                        aria-expanded={open}
                        disabled={isDisabled}
                        className={cn(
                            'w-full justify-between font-normal',
                            !value && 'text-muted-foreground',
                        )}
                    >
                        <span className="truncate">{value || placeholder}</span>
                        <ChevronsUpDown className="h-4 w-4 shrink-0 opacity-50" />
                    </Button>
                </PopoverTrigger>
                <PopoverContent
                    className="w-(--radix-popover-trigger-width) min-w-48 p-0"
                    align="start"
                >
                    <Command shouldFilter={false}>
                        <CommandInput
                            placeholder="Search station..."
                            value={query}
                            onValueChange={setQuery}
                        />
                        <CommandList>
                            <CommandEmpty>No station found.</CommandEmpty>
                            <CommandGroup>
                                {filteredStations.map(
                                    ({ stationNumber, hasPc }) => (
                                        <CommandItem
                                            key={stationNumber}
                                            value={stationNumber}
                                            onSelect={() =>
                                                handleSelect(stationNumber)
                                            }
                                            className="cursor-pointer"
                                        >
                                            <Check
                                                className={cn(
                                                    'h-4 w-4',
                                                    value === stationNumber
                                                        ? 'opacity-100'
                                                        : 'opacity-0',
                                                )}
                                            />
                                            {stationNumber}
                                            {!hasPc && (
                                                <span className="ml-auto text-xs text-muted-foreground">
                                                    No PC
                                                </span>
                                            )}
                                        </CommandItem>
                                    ),
                                )}
                            </CommandGroup>
                        </CommandList>
                    </Command>
                    {value && (
                        <div className="border-t p-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="w-full"
                                onClick={() => handleSelect('')}
                            >
                                Clear
                            </Button>
                        </div>
                    )}
                </PopoverContent>
            </Popover>
        </div>
    );
}
