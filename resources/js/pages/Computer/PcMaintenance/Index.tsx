import PaginationNav, { PaginationLink } from '@/components/pagination-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DatePicker } from '@/components/ui/date-picker';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Calendar,
    Edit,
    Filter,
    Monitor,
    Pause,
    Play,
    Plus,
    RefreshCw,
    Search,
    Wrench,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

import { Can } from '@/components/authorization';
import { DeleteConfirmDialog } from '@/components/DeleteConfirmDialog';
import { LoadingOverlay } from '@/components/LoadingOverlay';
import { PageHeader } from '@/components/PageHeader';
import {
    StationNumberSelect,
    StationOption,
} from '@/components/station-number-select';
import { TableSkeleton } from '@/components/TableSkeleton';
import {
    useFlashMessage,
    usePageLoading,
    usePageMeta,
    withReturnTo,
} from '@/hooks';
import { usePermission } from '@/hooks/useAuthorization';
import {
    bulkUpdate as pcMaintenanceBulkUpdateRoute,
    create as pcMaintenanceCreateRoute,
    destroy as pcMaintenanceDestroyRoute,
    edit as pcMaintenanceEditRoute,
    index as pcMaintenanceIndexRoute,
} from '@/routes/pc-maintenance';
import { index as pcSpecsIndexRoute } from '@/routes/pcspecs';

interface PcSpec {
    id: number;
    pc_number: string;
}

interface Site {
    id: number;
    name: string;
}

interface CurrentStation {
    id: number;
    station_number: string;
    site: Site | null;
}

interface Maintenance {
    id: number;
    pc_spec_id: number;
    last_maintenance_date: string;
    next_due_date: string;
    maintenance_type: string | null;
    notes: string | null;
    performed_by: string | null;
    status: 'completed' | 'pending' | 'overdue';
    created_at: string;
    updated_at: string;
    pc_spec: PcSpec;
    current_station: CurrentStation | null;
}

interface Meta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

interface PaginatedMaintenances {
    data: Maintenance[];
    links?: PaginationLink[];
    meta?: Meta;
}

interface Filters {
    status?: string;
    search?: string;
    site?: string;
    assignment?: string;
    station_from?: string;
    station_to?: string;
}

interface IndexProps {
    maintenances: PaginatedMaintenances;
    sites: Site[];
    stations: StationOption[];
    filters?: Filters;
    allMatchingIds: number[];
}

export default function Index({
    maintenances,
    sites,
    stations,
    filters = {},
    allMatchingIds,
}: IndexProps) {
    const { title, breadcrumbs } = usePageMeta({
        title: 'PC Maintenance',
        breadcrumbs: [
            { title: 'PC Specs', href: pcSpecsIndexRoute().url },
            { title: 'PC Maintenance', href: pcMaintenanceIndexRoute().url },
        ],
    });

    useFlashMessage();
    const isPageLoading = usePageLoading();
    const { can } = usePermission();

    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || 'all');
    const [siteFilter, setSiteFilter] = useState(filters.site || 'all');
    const [assignmentFilter, setAssignmentFilter] = useState(
        filters.assignment || 'assigned',
    );
    const [stationFrom, setStationFrom] = useState(
        filters.site ? filters.station_from || '' : '',
    );
    const [stationTo, setStationTo] = useState(
        filters.site ? filters.station_to || '' : '',
    );
    const [isFilterLoading, setIsFilterLoading] = useState(false);
    const [isMutating, setIsMutating] = useState(false);
    const [lastRefresh, setLastRefresh] = useState<Date>(new Date());
    const [autoRefreshEnabled, setAutoRefreshEnabled] = useState(false);

    // LocalStorage keys for persisting selection
    const LOCAL_STORAGE_KEY = 'pc_maintenance_selected_ids';
    const LOCAL_STORAGE_TIMESTAMP_KEY = 'pc_maintenance_selected_ids_timestamp';
    const EXPIRY_TIME_MS = 15 * 60 * 1000; // 15 minutes

    // Bulk selection state - persisted in localStorage
    const [selectedIds, setSelectedIds] = useState<number[]>(() => {
        try {
            const stored = localStorage.getItem(LOCAL_STORAGE_KEY);
            const timestamp = localStorage.getItem(LOCAL_STORAGE_TIMESTAMP_KEY);

            if (stored && timestamp) {
                const age = Date.now() - parseInt(timestamp, 10);
                if (age < EXPIRY_TIME_MS) {
                    return JSON.parse(stored);
                } else {
                    // Clear expired data
                    localStorage.removeItem(LOCAL_STORAGE_KEY);
                    localStorage.removeItem(LOCAL_STORAGE_TIMESTAMP_KEY);
                }
            }
            return [];
        } catch {
            return [];
        }
    });
    const [isAllRecordsSelected, setIsAllRecordsSelected] = useState(false);
    const [isBulkUpdateOpen, setIsBulkUpdateOpen] = useState(false);

    // Save selectedIds to localStorage on change
    useEffect(() => {
        try {
            if (selectedIds.length > 0) {
                localStorage.setItem(
                    LOCAL_STORAGE_KEY,
                    JSON.stringify(selectedIds),
                );
                localStorage.setItem(
                    LOCAL_STORAGE_TIMESTAMP_KEY,
                    Date.now().toString(),
                );
            } else {
                localStorage.removeItem(LOCAL_STORAGE_KEY);
                localStorage.removeItem(LOCAL_STORAGE_TIMESTAMP_KEY);
            }
        } catch {
            // Ignore localStorage errors
        }
    }, [selectedIds]);

    // Bulk update form
    const bulkUpdateForm = useForm({
        ids: [] as number[],
        last_maintenance_date: new Date().toISOString().split('T')[0],
        next_due_date: '',
        maintenance_type: '',
        performed_by: '',
        status: 'completed' as 'completed' | 'pending' | 'overdue',
        notes: '',
    });

    // Auto-calculate next_due_date when last_maintenance_date changes
    useEffect(() => {
        if (bulkUpdateForm.data.last_maintenance_date) {
            const lastDate = new Date(
                bulkUpdateForm.data.last_maintenance_date,
            );
            lastDate.setMonth(lastDate.getMonth() + 4);
            bulkUpdateForm.setData(
                'next_due_date',
                lastDate.toISOString().split('T')[0],
            );
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [bulkUpdateForm.data.last_maintenance_date]);

    // When "select all records" is active, sync selectedIds with allMatchingIds
    useEffect(() => {
        if (isAllRecordsSelected) {
            setSelectedIds(allMatchingIds);
        }
    }, [isAllRecordsSelected, allMatchingIds]);

    const showClearFilters =
        Boolean(search.trim()) ||
        status !== 'all' ||
        siteFilter !== 'all' ||
        assignmentFilter !== 'assigned' ||
        Boolean(stationFrom) ||
        Boolean(stationTo);

    // Current page IDs
    const currentPageIds = maintenances.data.map((m) => m.id);

    // Selection handlers
    const isCurrentPageAllSelected =
        currentPageIds.length > 0 &&
        currentPageIds.every((id) => selectedIds.includes(id));
    const isCurrentPagePartiallySelected =
        currentPageIds.some((id) => selectedIds.includes(id)) &&
        !isCurrentPageAllSelected;

    // Handle header checkbox - toggles between: none -> current page -> all records -> none
    const handleSelectAll = (checked: boolean) => {
        if (checked) {
            if (!isCurrentPageAllSelected) {
                // First click: select current page items (add to existing selection)
                setSelectedIds((prev) => [
                    ...new Set([...prev, ...currentPageIds]),
                ]);
            }
        } else {
            // Uncheck: clear all selections
            setSelectedIds([]);
            setIsAllRecordsSelected(false);
        }
    };

    // Handle "Select all X records" button click
    const handleSelectAllRecords = () => {
        setIsAllRecordsSelected(true);
        setSelectedIds(allMatchingIds);
    };

    // Handle individual checkbox
    const handleSelectOne = (id: number, checked: boolean) => {
        if (checked) {
            setSelectedIds((prev) => [...prev, id]);
        } else {
            setSelectedIds((prev) => prev.filter((i) => i !== id));
            // If user unchecks one while "all records" is selected, turn off all-records mode
            if (isAllRecordsSelected) {
                setIsAllRecordsSelected(false);
            }
        }
    };

    // Clear all selections (including localStorage)
    const handleClearSelection = () => {
        setSelectedIds([]);
        setIsAllRecordsSelected(false);
        try {
            localStorage.removeItem(LOCAL_STORAGE_KEY);
            localStorage.removeItem(LOCAL_STORAGE_TIMESTAMP_KEY);
        } catch {
            // Ignore localStorage errors
        }
    };

    const handleOpenBulkUpdate = () => {
        bulkUpdateForm.setData('ids', selectedIds);
        setIsBulkUpdateOpen(true);
    };

    const handleBulkUpdate = () => {
        bulkUpdateForm.post(pcMaintenanceBulkUpdateRoute().url, {
            preserveScroll: true,
            onSuccess: () => {
                setIsBulkUpdateOpen(false);
                setSelectedIds([]);
                setIsAllRecordsSelected(false);
                bulkUpdateForm.reset();
                // Clear localStorage after successful update
                try {
                    localStorage.removeItem(LOCAL_STORAGE_KEY);
                    localStorage.removeItem(LOCAL_STORAGE_TIMESTAMP_KEY);
                } catch {
                    // Ignore localStorage errors
                }
                toast.success('Maintenance records updated successfully');
            },
            onError: () => {
                toast.error('Failed to update maintenance records');
            },
        });
    };

    // Station numbers repeat across sites, so the range is re-picked per site
    const handleSiteChange = (value: string) => {
        setSiteFilter(value);
        setStationFrom('');
        setStationTo('');
    };

    const buildFilterParams = useCallback(() => {
        const params: Record<string, string> = {};
        if (search.trim()) {
            params.search = search.trim();
        }
        if (status !== 'all') {
            params.status = status;
        }
        if (siteFilter !== 'all') {
            params.site = siteFilter;
            if (stationFrom) {
                params.station_from = stationFrom;
            }
            if (stationTo) {
                params.station_to = stationTo;
            }
        }
        if (assignmentFilter !== 'assigned') {
            params.assignment = assignmentFilter;
        }
        return params;
    }, [search, status, siteFilter, assignmentFilter, stationFrom, stationTo]);

    const requestWithFilters = (
        params: Record<string, string>,
        clearSelection = false,
    ) => {
        setIsFilterLoading(true);
        if (clearSelection) {
            setSelectedIds([]);
            setIsAllRecordsSelected(false);
            // Clear localStorage when filters change
            try {
                localStorage.removeItem(LOCAL_STORAGE_KEY);
                localStorage.removeItem(LOCAL_STORAGE_TIMESTAMP_KEY);
            } catch {
                // Ignore localStorage errors
            }
        }
        router.get(pcMaintenanceIndexRoute().url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: () => setLastRefresh(new Date()),
            onFinish: () => setIsFilterLoading(false),
        });
    };

    const handleApplyFilters = () => {
        // Clear selection when filters change since the dataset changes
        requestWithFilters(buildFilterParams(), true);
    };

    const handleClearFilters = () => {
        setSearch('');
        setStatus('all');
        setSiteFilter('all');
        setAssignmentFilter('assigned');
        setStationFrom('');
        setStationTo('');
        requestWithFilters({}, true);
    };

    const handleManualRefresh = () => {
        // Keep selection on manual refresh
        requestWithFilters(buildFilterParams(), false);
    };

    // Auto-refresh every 30 seconds
    const isPollingRef = useRef(false);
    useEffect(() => {
        if (!autoRefreshEnabled) return;
        const interval = setInterval(() => {
            if (isPollingRef.current) return;
            isPollingRef.current = true;
            router.get(pcMaintenanceIndexRoute().url, buildFilterParams(), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['maintenances', 'allMatchingIds'],
                onSuccess: () => setLastRefresh(new Date()),
                onFinish: () => {
                    isPollingRef.current = false;
                },
            });
        }, 30000);

        return () => clearInterval(interval);
    }, [autoRefreshEnabled, buildFilterParams]);

    const handleDelete = (id: number) => {
        setIsMutating(true);
        router.delete(pcMaintenanceDestroyRoute(id).url, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onSuccess: () => {
                toast.success('Maintenance record deleted successfully');
                setLastRefresh(new Date());
            },
            onError: () => {
                toast.error('Failed to delete maintenance record');
            },
            onFinish: () => setIsMutating(false),
        });
    };

    const formatDate = (dateString: string) => {
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: '2-digit',
        });
    };

    const getDaysUntil = (dateString: string): number => {
        const today = new Date();
        const dueDate = new Date(dateString);
        const diffTime = dueDate.getTime() - today.getTime();
        return Math.ceil(diffTime / (1000 * 60 * 60 * 24));
    };

    const isDatePast = (dateString: string): boolean => {
        return new Date(dateString) < new Date();
    };

    const getStatusBadge = (maintenance: Maintenance) => {
        const daysUntil = getDaysUntil(maintenance.next_due_date);

        if (maintenance.status === 'completed') {
            return (
                <Badge variant="default" className="bg-green-500">
                    Completed
                </Badge>
            );
        } else if (
            maintenance.status === 'overdue' ||
            isDatePast(maintenance.next_due_date)
        ) {
            return <Badge variant="destructive">Overdue</Badge>;
        } else if (daysUntil <= 7) {
            return (
                <Badge variant="secondary" className="bg-yellow-500 text-white">
                    Due Soon
                </Badge>
            );
        } else {
            return <Badge variant="outline">Pending</Badge>;
        }
    };

    const getDaysUntilText = (dueDate: string) => {
        const days = getDaysUntil(dueDate);
        if (days < 0) {
            return `${Math.abs(days)} days overdue`;
        } else if (days === 0) {
            return 'Due today';
        } else if (days === 1) {
            return '1 day left';
        } else {
            return `${days} days left`;
        }
    };

    const paginationMeta: Meta = maintenances.meta || {
        current_page: 1,
        last_page: 1,
        per_page: maintenances.data.length || 1,
        total: maintenances.data.length,
    };
    const paginationLinks = maintenances.links || [];
    const hasData = maintenances.data.length > 0;
    const showingStart = hasData
        ? paginationMeta.per_page * (paginationMeta.current_page - 1) + 1
        : 0;
    const showingEnd = hasData
        ? showingStart + maintenances.data.length - 1
        : 0;
    const summaryText = hasData
        ? `Showing ${showingStart}-${showingEnd} of ${paginationMeta.total} maintenance records`
        : 'No maintenance records to display';

    const overlayMessage = isMutating
        ? 'Processing request...'
        : 'Loading maintenance records...';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <div className="relative flex h-full flex-1 flex-col gap-4 rounded-xl p-3">
                <LoadingOverlay
                    isLoading={isPageLoading || isFilterLoading || isMutating}
                    message={overlayMessage}
                />

                <PageHeader
                    title="PC Maintenance"
                    description="Track PC maintenance schedules and history"
                />

                <div className="flex flex-col gap-4">
                    <div className="flex flex-col flex-wrap items-start gap-3 sm:flex-row sm:items-center">
                        <div className="relative w-full sm:w-56">
                            <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                            <Input
                                placeholder="Search PC..."
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                onKeyDown={(event) =>
                                    event.key === 'Enter' &&
                                    handleApplyFilters()
                                }
                                className="pl-8"
                            />
                        </div>

                        <Select
                            value={assignmentFilter}
                            onValueChange={setAssignmentFilter}
                        >
                            <SelectTrigger className="w-full sm:w-40">
                                <SelectValue placeholder="Assignment" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="assigned">
                                    Assigned
                                </SelectItem>
                                <SelectItem value="unassigned">
                                    Unassigned
                                </SelectItem>
                                <SelectItem value="all">All PCs</SelectItem>
                            </SelectContent>
                        </Select>

                        <Select
                            value={siteFilter}
                            onValueChange={handleSiteChange}
                        >
                            <SelectTrigger className="w-full sm:w-32">
                                <SelectValue placeholder="All sites" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All sites</SelectItem>
                                {sites.map((site) => (
                                    <SelectItem
                                        key={site.id}
                                        value={site.id.toString()}
                                    >
                                        {site.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <div className="flex items-center gap-1.5">
                            <span className="shrink-0 text-xs text-muted-foreground">
                                Station
                            </span>
                            <StationNumberSelect
                                stations={stations}
                                siteId={
                                    siteFilter === 'all' ? null : siteFilter
                                }
                                value={stationFrom}
                                onChange={setStationFrom}
                                placeholder="From"
                                className="w-28"
                            />
                            <span className="text-xs text-muted-foreground">
                                –
                            </span>
                            <StationNumberSelect
                                stations={stations}
                                siteId={
                                    siteFilter === 'all' ? null : siteFilter
                                }
                                value={stationTo}
                                onChange={setStationTo}
                                placeholder="To"
                                className="w-28"
                            />
                        </div>

                        <Select value={status} onValueChange={setStatus}>
                            <SelectTrigger className="w-full sm:w-36">
                                <SelectValue placeholder="All statuses" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All statuses
                                </SelectItem>
                                <SelectItem value="completed">
                                    Completed
                                </SelectItem>
                                <SelectItem value="pending">Pending</SelectItem>
                                <SelectItem value="overdue">Overdue</SelectItem>
                            </SelectContent>
                        </Select>

                        <div className="ml-auto flex items-center gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={handleApplyFilters}
                                disabled={isFilterLoading}
                            >
                                <Filter className="mr-1.5 h-3.5 w-3.5" />
                                Filter
                            </Button>

                            {showClearFilters && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleClearFilters}
                                    disabled={isFilterLoading}
                                >
                                    Reset
                                </Button>
                            )}

                            <Button
                                variant="ghost"
                                size="icon"
                                className="h-8 w-8"
                                onClick={handleManualRefresh}
                                disabled={isFilterLoading}
                                title="Refresh"
                            >
                                <RefreshCw className="h-3.5 w-3.5" />
                            </Button>
                            <Button
                                variant={
                                    autoRefreshEnabled ? 'default' : 'ghost'
                                }
                                size="icon"
                                className="h-8 w-8"
                                onClick={() =>
                                    setAutoRefreshEnabled(!autoRefreshEnabled)
                                }
                                title={
                                    autoRefreshEnabled
                                        ? 'Disable auto-refresh'
                                        : 'Enable auto-refresh (30s)'
                                }
                            >
                                {autoRefreshEnabled ? (
                                    <Pause className="h-3.5 w-3.5" />
                                ) : (
                                    <Play className="h-3.5 w-3.5" />
                                )}
                            </Button>

                            {can('pc_maintenance.create') && (
                                <Link
                                    href={withReturnTo(
                                        pcMaintenanceCreateRoute().url,
                                    )}
                                >
                                    <Button size="sm">
                                        <Plus className="mr-1.5 h-3.5 w-3.5" />
                                        Add Record
                                    </Button>
                                </Link>
                            )}
                        </div>
                    </div>

                    <div className="flex items-center justify-between text-sm">
                        <div className="text-muted-foreground">
                            {summaryText}
                            {showClearFilters && hasData ? ' (filtered)' : ''}
                        </div>
                        <div className="text-xs text-muted-foreground">
                            Last updated: {lastRefresh.toLocaleTimeString()}
                        </div>
                    </div>

                    {/* Bulk Action Bar */}
                    {selectedIds.length > 0 && can('pc_maintenance.edit') && (
                        <div className="flex flex-col items-start gap-3 rounded-lg bg-muted p-3 sm:flex-row sm:items-center">
                            <div className="flex flex-col items-start gap-2 sm:flex-row sm:items-center">
                                <span className="text-sm font-medium">
                                    {isAllRecordsSelected
                                        ? `All ${allMatchingIds.length} record${allMatchingIds.length > 1 ? 's' : ''} selected`
                                        : `${selectedIds.length} record${selectedIds.length > 1 ? 's' : ''} selected`}
                                </span>
                                {!isAllRecordsSelected &&
                                    selectedIds.length <
                                        allMatchingIds.length &&
                                    allMatchingIds.length >
                                        currentPageIds.length && (
                                        <Button
                                            variant="link"
                                            size="sm"
                                            className="h-auto p-0 text-primary"
                                            onClick={handleSelectAllRecords}
                                        >
                                            Select all {allMatchingIds.length}{' '}
                                            records
                                        </Button>
                                    )}
                            </div>
                            <div className="flex gap-2">
                                <Button
                                    size="sm"
                                    onClick={handleOpenBulkUpdate}
                                >
                                    <Wrench className="mr-2 h-4 w-4" />
                                    Bulk Update Maintenance
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleClearSelection}
                                >
                                    Clear Selection
                                </Button>
                            </div>
                        </div>
                    )}
                </div>

                {/* Desktop Table View */}
                <div className="hidden overflow-hidden rounded-lg border bg-card md:block">
                    {isPageLoading ? (
                        <TableSkeleton columns={12} rows={8} />
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-muted/50">
                                            {can('pc_maintenance.edit') && (
                                                <TableHead className="w-12">
                                                    <Checkbox
                                                        checked={
                                                            isAllRecordsSelected ||
                                                            isCurrentPageAllSelected
                                                        }
                                                        ref={(el) => {
                                                            if (el) {
                                                                (
                                                                    el as HTMLButtonElement
                                                                ).dataset.state =
                                                                    isCurrentPagePartiallySelected
                                                                        ? 'indeterminate'
                                                                        : isAllRecordsSelected ||
                                                                            isCurrentPageAllSelected
                                                                          ? 'checked'
                                                                          : 'unchecked';
                                                            }
                                                        }}
                                                        onCheckedChange={
                                                            handleSelectAll
                                                        }
                                                        aria-label="Select all on this page"
                                                    />
                                                </TableHead>
                                            )}
                                            <TableHead>Stock Number</TableHead>
                                            <TableHead>
                                                Current Station
                                            </TableHead>
                                            <TableHead>Site</TableHead>
                                            <TableHead>
                                                Maintenance Type
                                            </TableHead>
                                            <TableHead>
                                                Maintenance Date
                                            </TableHead>
                                            <TableHead>
                                                Days Until Due
                                            </TableHead>
                                            <TableHead>Performed By</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead className="text-right">
                                                Actions
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {!hasData ? (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={
                                                        can(
                                                            'pc_maintenance.edit',
                                                        )
                                                            ? 10
                                                            : 9
                                                    }
                                                    className="py-8 text-center"
                                                >
                                                    <Calendar className="mx-auto mb-2 h-12 w-12 text-muted-foreground" />
                                                    <p className="text-muted-foreground">
                                                        No maintenance records
                                                        found
                                                    </p>
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            maintenances.data.map(
                                                (maintenance) => (
                                                    <TableRow
                                                        key={maintenance.id}
                                                        className={
                                                            selectedIds.includes(
                                                                maintenance.id,
                                                            )
                                                                ? 'bg-muted/50'
                                                                : ''
                                                        }
                                                    >
                                                        {can(
                                                            'pc_maintenance.edit',
                                                        ) && (
                                                            <TableCell>
                                                                <Checkbox
                                                                    checked={selectedIds.includes(
                                                                        maintenance.id,
                                                                    )}
                                                                    onCheckedChange={(
                                                                        checked,
                                                                    ) =>
                                                                        handleSelectOne(
                                                                            maintenance.id,
                                                                            checked as boolean,
                                                                        )
                                                                    }
                                                                    aria-label={`Select ${maintenance.pc_spec?.pc_number}`}
                                                                />
                                                            </TableCell>
                                                        )}
                                                        <TableCell className="font-medium">
                                                            {maintenance.pc_spec
                                                                ?.pc_number ||
                                                                'N/A'}
                                                        </TableCell>
                                                        <TableCell>
                                                            {maintenance
                                                                .current_station
                                                                ?.station_number || (
                                                                <span className="text-muted-foreground italic">
                                                                    Not assigned
                                                                </span>
                                                            )}
                                                        </TableCell>
                                                        <TableCell>
                                                            {maintenance
                                                                .current_station
                                                                ?.site
                                                                ?.name || (
                                                                <span className="text-muted-foreground italic">
                                                                    -
                                                                </span>
                                                            )}
                                                        </TableCell>
                                                        <TableCell>
                                                            {maintenance.maintenance_type ||
                                                                'N/A'}
                                                        </TableCell>
                                                        <TableCell>
                                                            <div className="text-sm">
                                                                <div>
                                                                    {formatDate(
                                                                        maintenance.last_maintenance_date,
                                                                    )}
                                                                </div>
                                                                <div className="text-xs text-muted-foreground">
                                                                    Due:{' '}
                                                                    {formatDate(
                                                                        maintenance.next_due_date,
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </TableCell>
                                                        <TableCell>
                                                            <span
                                                                className={
                                                                    isDatePast(
                                                                        maintenance.next_due_date,
                                                                    )
                                                                        ? 'font-semibold text-red-600'
                                                                        : getDaysUntil(
                                                                                maintenance.next_due_date,
                                                                            ) <=
                                                                            7
                                                                          ? 'font-semibold text-yellow-600'
                                                                          : ''
                                                                }
                                                            >
                                                                {getDaysUntilText(
                                                                    maintenance.next_due_date,
                                                                )}
                                                            </span>
                                                        </TableCell>
                                                        <TableCell>
                                                            {maintenance.performed_by ||
                                                                'N/A'}
                                                        </TableCell>
                                                        <TableCell>
                                                            {getStatusBadge(
                                                                maintenance,
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right">
                                                            <div className="flex justify-end gap-2">
                                                                <Can permission="pc_maintenance.edit">
                                                                    <Link
                                                                        href={withReturnTo(
                                                                            pcMaintenanceEditRoute(
                                                                                maintenance.id,
                                                                            )
                                                                                .url,
                                                                        )}
                                                                    >
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="sm"
                                                                            disabled={
                                                                                isMutating
                                                                            }
                                                                        >
                                                                            <Edit className="h-4 w-4" />
                                                                        </Button>
                                                                    </Link>
                                                                </Can>
                                                                <Can permission="pc_maintenance.delete">
                                                                    <DeleteConfirmDialog
                                                                        onConfirm={() =>
                                                                            handleDelete(
                                                                                maintenance.id,
                                                                            )
                                                                        }
                                                                        title="Delete Maintenance Record"
                                                                        description={`Are you sure you want to delete this maintenance record for PC ${maintenance.pc_spec?.pc_number}? This action cannot be undone.`}
                                                                        disabled={
                                                                            isMutating
                                                                        }
                                                                        triggerClassName="bg-transparent text-destructive hover:bg-transparent hover:text-destructive/90"
                                                                        triggerLabel=""
                                                                    />
                                                                </Can>
                                                            </div>
                                                        </TableCell>
                                                    </TableRow>
                                                ),
                                            )
                                        )}
                                    </TableBody>
                                </Table>
                            </div>

                            {paginationLinks.length > 0 && (
                                <div className="flex justify-center border-t px-4 py-3">
                                    <PaginationNav links={paginationLinks} />
                                </div>
                            )}
                        </>
                    )}
                </div>

                {/* Mobile Card View */}
                <div className="space-y-4 md:hidden">
                    {!hasData ? (
                        <div className="rounded-lg border bg-card py-8 text-center">
                            <Calendar className="mx-auto mb-2 h-12 w-12 text-muted-foreground" />
                            <p className="text-muted-foreground">
                                No maintenance records found
                            </p>
                        </div>
                    ) : (
                        maintenances.data.map((maintenance) => (
                            <div
                                key={maintenance.id}
                                className={`space-y-3 rounded-lg border bg-card p-4 shadow-sm ${selectedIds.includes(maintenance.id) ? 'ring-2 ring-primary' : ''}`}
                            >
                                <div className="flex items-start justify-between">
                                    <div className="flex items-start gap-3">
                                        {can('pc_maintenance.edit') && (
                                            <Checkbox
                                                checked={selectedIds.includes(
                                                    maintenance.id,
                                                )}
                                                onCheckedChange={(checked) =>
                                                    handleSelectOne(
                                                        maintenance.id,
                                                        checked as boolean,
                                                    )
                                                }
                                                aria-label={`Select ${maintenance.pc_spec?.pc_number}`}
                                                className="mt-1"
                                            />
                                        )}
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <Monitor className="h-4 w-4 text-muted-foreground" />
                                                <span className="font-semibold">
                                                    {maintenance.pc_spec
                                                        ?.pc_number || 'N/A'}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    {getStatusBadge(maintenance)}
                                </div>

                                <div className="grid grid-cols-2 gap-2 text-sm">
                                    <div>
                                        <span className="text-muted-foreground">
                                            Station:
                                        </span>
                                        <p className="font-medium">
                                            {maintenance.current_station
                                                ?.station_number || (
                                                <span className="text-muted-foreground italic">
                                                    Not assigned
                                                </span>
                                            )}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground">
                                            Site:
                                        </span>
                                        <p className="font-medium">
                                            {maintenance.current_station?.site
                                                ?.name || '-'}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground">
                                            Type:
                                        </span>
                                        <p className="font-medium">
                                            {maintenance.maintenance_type ||
                                                'N/A'}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground">
                                            Performed By:
                                        </span>
                                        <p className="font-medium">
                                            {maintenance.performed_by || 'N/A'}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground">
                                            Last Maintenance:
                                        </span>
                                        <p className="font-medium">
                                            {formatDate(
                                                maintenance.last_maintenance_date,
                                            )}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground">
                                            Next Due:
                                        </span>
                                        <p className="font-medium">
                                            {formatDate(
                                                maintenance.next_due_date,
                                            )}
                                        </p>
                                    </div>
                                </div>

                                <div className="text-sm">
                                    <span
                                        className={
                                            isDatePast(
                                                maintenance.next_due_date,
                                            )
                                                ? 'font-semibold text-red-600'
                                                : getDaysUntil(
                                                        maintenance.next_due_date,
                                                    ) <= 7
                                                  ? 'font-semibold text-yellow-600'
                                                  : 'text-muted-foreground'
                                        }
                                    >
                                        {getDaysUntilText(
                                            maintenance.next_due_date,
                                        )}
                                    </span>
                                </div>

                                <div className="flex justify-end gap-2 border-t pt-2">
                                    <Can permission="pc_maintenance.edit">
                                        <Link
                                            href={withReturnTo(
                                                pcMaintenanceEditRoute(
                                                    maintenance.id,
                                                ).url,
                                            )}
                                        >
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={isMutating}
                                            >
                                                <Edit className="mr-1 h-4 w-4" />
                                                Edit
                                            </Button>
                                        </Link>
                                    </Can>
                                    <Can permission="pc_maintenance.delete">
                                        <DeleteConfirmDialog
                                            onConfirm={() =>
                                                handleDelete(maintenance.id)
                                            }
                                            title="Delete Maintenance Record"
                                            description={`Are you sure you want to delete this maintenance record for PC ${maintenance.pc_spec?.pc_number}? This action cannot be undone.`}
                                            disabled={isMutating}
                                            triggerClassName="bg-transparent text-destructive hover:bg-transparent hover:text-destructive/90"
                                            triggerLabel="Delete"
                                        />
                                    </Can>
                                </div>
                            </div>
                        ))
                    )}

                    {paginationLinks.length > 0 && (
                        <div className="flex justify-center">
                            <PaginationNav links={paginationLinks} />
                        </div>
                    )}
                </div>

                {/* Bulk Update Dialog */}
                <Dialog
                    open={isBulkUpdateOpen}
                    onOpenChange={setIsBulkUpdateOpen}
                >
                    <DialogContent className="max-w-[95vw] sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>
                                Bulk Update Maintenance Records
                            </DialogTitle>
                            <DialogDescription>
                                Update maintenance information for{' '}
                                {bulkUpdateForm.data.ids.length} selected PC
                                {bulkUpdateForm.data.ids.length > 1 ? 's' : ''}.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-4 py-4">
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="bulk-last-date">
                                        Last Maintenance Date
                                    </Label>
                                    <DatePicker
                                        value={
                                            bulkUpdateForm.data
                                                .last_maintenance_date
                                        }
                                        onChange={(value) =>
                                            bulkUpdateForm.setData(
                                                'last_maintenance_date',
                                                value,
                                            )
                                        }
                                        placeholder="Select date"
                                    />
                                    {bulkUpdateForm.errors
                                        .last_maintenance_date && (
                                        <p className="text-sm text-destructive">
                                            {
                                                bulkUpdateForm.errors
                                                    .last_maintenance_date
                                            }
                                        </p>
                                    )}
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="bulk-next-date">
                                        Next Due Date
                                    </Label>
                                    <DatePicker
                                        value={
                                            bulkUpdateForm.data.next_due_date
                                        }
                                        onChange={(value) =>
                                            bulkUpdateForm.setData(
                                                'next_due_date',
                                                value,
                                            )
                                        }
                                        placeholder="Select date"
                                    />
                                    {bulkUpdateForm.errors.next_due_date && (
                                        <p className="text-sm text-destructive">
                                            {
                                                bulkUpdateForm.errors
                                                    .next_due_date
                                            }
                                        </p>
                                    )}
                                </div>
                            </div>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="bulk-type">
                                        Maintenance Type
                                    </Label>
                                    <Input
                                        id="bulk-type"
                                        placeholder="e.g., Quarterly, Annual"
                                        value={
                                            bulkUpdateForm.data.maintenance_type
                                        }
                                        onChange={(e) =>
                                            bulkUpdateForm.setData(
                                                'maintenance_type',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="bulk-performed-by">
                                        Performed By
                                    </Label>
                                    <Input
                                        id="bulk-performed-by"
                                        placeholder="Technician name"
                                        value={bulkUpdateForm.data.performed_by}
                                        onChange={(e) =>
                                            bulkUpdateForm.setData(
                                                'performed_by',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="bulk-status">Status</Label>
                                <Select
                                    value={bulkUpdateForm.data.status}
                                    onValueChange={(
                                        value:
                                            'completed' | 'pending' | 'overdue',
                                    ) =>
                                        bulkUpdateForm.setData('status', value)
                                    }
                                >
                                    <SelectTrigger id="bulk-status">
                                        <SelectValue placeholder="Select status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="completed">
                                            Completed
                                        </SelectItem>
                                        <SelectItem value="pending">
                                            Pending
                                        </SelectItem>
                                        <SelectItem value="overdue">
                                            Overdue
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                {bulkUpdateForm.errors.status && (
                                    <p className="text-sm text-destructive">
                                        {bulkUpdateForm.errors.status}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="bulk-notes">Notes</Label>
                                <Textarea
                                    id="bulk-notes"
                                    placeholder="Optional notes about this maintenance"
                                    value={bulkUpdateForm.data.notes}
                                    onChange={(e) =>
                                        bulkUpdateForm.setData(
                                            'notes',
                                            e.target.value,
                                        )
                                    }
                                    rows={3}
                                />
                            </div>
                        </div>
                        <DialogFooter className="flex-col gap-2 sm:flex-row">
                            <Button
                                variant="outline"
                                onClick={() => setIsBulkUpdateOpen(false)}
                                disabled={bulkUpdateForm.processing}
                            >
                                Cancel
                            </Button>
                            <Button
                                onClick={handleBulkUpdate}
                                disabled={bulkUpdateForm.processing}
                            >
                                {bulkUpdateForm.processing
                                    ? 'Updating...'
                                    : `Update ${bulkUpdateForm.data.ids.length} Record${bulkUpdateForm.data.ids.length > 1 ? 's' : ''}`}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
