import { Can } from '@/components/authorization';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { format, getYear, parseISO } from 'date-fns';
import React, { useEffect, useMemo, useRef, useState } from 'react';

import { LoadingOverlay } from '@/components/LoadingOverlay';
import { PageHeader } from '@/components/PageHeader';
import { TableSkeleton } from '@/components/TableSkeleton';
import {
    MultiSelectFilter,
    multiSelectToParam,
    parseMultiSelectParam,
} from '@/components/multi-select-filter';
import PaginationNav from '@/components/pagination-nav';
import { Calendar as CalendarPicker } from '@/components/ui/calendar';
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
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Progress } from '@/components/ui/progress';
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useFlashMessage, usePageLoading, usePageMeta } from '@/hooks';
import { usePermission } from '@/hooks/use-permission';
import { csrfHeaders } from '@/lib/csrf';
import { formatLeaveDays } from '@/lib/leave-utils';
import {
    cancel as leaveCancelRoute,
    create as leaveCreateRoute,
    destroy as leaveDestroyRoute,
    edit as leaveEditRoute,
    index as leaveIndexRoute,
    revertDenial as leaveRevertDenialRoute,
    show as leaveShowRoute,
} from '@/routes/leave-requests';
import {
    progress as leaveExportProgressRoute,
    start as leaveExportStartRoute,
} from '@/routes/leave-requests/export';
import {
    AlertTriangle,
    Ban,
    Calendar,
    CheckCircle,
    Clock,
    Download,
    Eye,
    FileImage,
    Filter,
    List,
    Pause,
    Pencil,
    Play,
    Plus,
    RefreshCw,
    RotateCcw,
    Trash2,
    UserX,
    XCircle,
} from 'lucide-react';
import { toast } from 'sonner';

interface User {
    id: number;
    name: string;
}

interface LeaveRequest {
    id: number;
    user: User;
    leave_type: string;
    start_date: string;
    end_date: string;
    days_requested: number;
    has_partial_denial: boolean;
    approved_days: number | null;
    campaign_department: string;
    status: string;
    credits_year: number | null;
    admin_approved_at: string | null;
    hr_approved_at: string | null;
    requires_tl_approval: boolean;
    tl_approved_at: string | null;
    tl_rejected: boolean;
    created_at: string;
    medical_cert_path: string | null;
    medical_cert_submitted: boolean;
    documents_count?: number;
    /** Whole-day absences within 30 days before the leave start date. */
    recent_absence_dates?: string[];
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

interface Employee {
    id: number;
    name: string;
}

type StatusTab =
    | 'all'
    | 'pending'
    | 'upcoming'
    | 'approved'
    | 'denied'
    | 'cancelled'
    | 'has_absence';

interface StatusCounts {
    all: number;
    pending: number;
    upcoming: number;
    approved: number;
    denied: number;
    cancelled: number;
    has_absence: number;
}

interface Props {
    leaveRequests: {
        data: LeaveRequest[];
        links?: PaginationLink[];
        meta?: PaginationMeta;
    };
    filters: {
        status?: string;
        type?: string;
        period?: string;
        employee_name?: string;
        campaign_department?: string;
        user_id?: string;
        cross_year?: string | boolean;
        date?: string;
    };
    statusCounts: StatusCounts;
    isAdmin: boolean;
    isTeamLead?: boolean;
    hasPendingRequests: boolean;
    crossYearCount?: number;
    auth: {
        user: {
            id: number;
            name: string;
        };
    };
    campaigns?: string[];
    allEmployees?: Employee[];
    teamLeadCampaignNames?: string[];
}

const statusTabs: {
    key: StatusTab;
    label: string;
    icon: React.ComponentType<{ className?: string }>;
}[] = [
        { key: 'all', label: 'All', icon: List },
        { key: 'has_absence', label: 'Has Absence', icon: UserX },
        { key: 'upcoming', label: 'Upcoming', icon: Calendar },
        { key: 'pending', label: 'Pending', icon: Clock },
        { key: 'approved', label: 'Approved', icon: CheckCircle },
        { key: 'denied', label: 'Denied', icon: XCircle },
        { key: 'cancelled', label: 'Cancelled', icon: Ban },
    ];

const formatAbsenceDates = (dates: string[]): string =>
    dates.map((date) => format(parseISO(date), 'MMM d, yyyy')).join(', ');

/** Flags a leave whose employee had a whole-day absence within 30 days before it starts. */
function AbsenceBadge({
    dates,
    showDates = false,
}: {
    dates?: string[];
    showDates?: boolean;
}) {
    if (!dates || dates.length === 0) return null;

    const badge = (
        <Badge
            variant="outline"
            className="gap-1 border-rose-300 bg-rose-100 text-rose-800"
        >
            HAS ABSENCE
            {dates.length > 1 && ` ×${dates.length}`}
        </Badge>
    );

    if (showDates) {
        return (
            <div className="flex flex-col items-end gap-0.5">
                {badge}
                <span className="text-right text-xs text-muted-foreground">
                    {formatAbsenceDates(dates)}
                </span>
            </div>
        );
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span tabIndex={0} className="w-fit">
                    {badge}
                </span>
            </TooltipTrigger>
            <TooltipContent>
                Whole-day absence within 30 days before this leave:{' '}
                {formatAbsenceDates(dates)}
            </TooltipContent>
        </Tooltip>
    );
}

/** Cross-year VL: filed in one year for leave starting in a later calendar year. */
const isCrossYearRequest = (r: LeaveRequest): boolean => {
    if (r.leave_type !== 'VL') return false;
    const filingYear = r.credits_year ?? getYear(parseISO(r.created_at));
    return getYear(parseISO(r.start_date)) > filingYear;
};

export default function Index({
    leaveRequests,
    filters,
    statusCounts,
    isAdmin,
    isTeamLead,
    auth,
    campaigns = [],
    allEmployees = [],
    teamLeadCampaignNames,
    crossYearCount = 0,
}: Props) {
    // Show employee column for admins and team leads (who can see other users' requests)
    const showEmployeeColumn = isAdmin || isTeamLead;

    const { title, breadcrumbs } = usePageMeta({
        title: 'Leave Requests',
        breadcrumbs: [
            { title: 'Form Requests', href: '/form-requests' },
            { title: 'Leave Requests', href: leaveIndexRoute().url },
        ],
    });

    useFlashMessage();
    const isPageLoading = usePageLoading();
    const { can } = usePermission();

    const [activeTab, setActiveTab] = useState<StatusTab>(
        (filters.status as StatusTab) || 'all',
    );
    const [selectedTypes, setSelectedTypes] = useState<string[]>(
        parseMultiSelectParam(filters.type),
    );
    const [filterPeriod, setFilterPeriod] = useState(filters.period || 'all');
    const [selectedUserIds, setSelectedUserIds] = useState<string[]>(
        parseMultiSelectParam(filters.user_id),
    );
    const [selectedCampaigns, setSelectedCampaigns] = useState<string[]>(
        parseMultiSelectParam(filters.campaign_department),
    );
    const [crossYearOnly, setCrossYearOnly] = useState<boolean>(
        filters.cross_year === true ||
        filters.cross_year === '1' ||
        filters.cross_year === 'true',
    );
    const [filterDate, setFilterDate] = useState<Date | undefined>(
        filters.date ? parseISO(filters.date) : undefined,
    );
    const [showCancelDialog, setShowCancelDialog] = useState(false);
    const [showDeleteDialog, setShowDeleteDialog] = useState(false);
    const [showRevertDialog, setShowRevertDialog] = useState(false);
    const [selectedLeaveId, setSelectedLeaveId] = useState<number | null>(null);
    const cancelForm = useForm({ cancellation_reason: '' });
    const revertForm = useForm({ revert_reason: '' });
    const [lastRefresh, setLastRefresh] = useState<Date>(new Date());
    const [autoRefreshEnabled, setAutoRefreshEnabled] = useState(false);

    // Export dialog state
    const [showExportDialog, setShowExportDialog] = useState(false);
    const [exportYear, setExportYear] = useState(new Date().getFullYear() - 1);
    const [isExporting, setIsExporting] = useState(false);
    const [exportProgress, setExportProgress] = useState({
        percent: 0,
        status: '',
    });
    const [requestsExportPercent, setRequestsExportPercent] = useState<
        number | null
    >(null);

    const paginationMeta: PaginationMeta = leaveRequests.meta || {
        current_page: 1,
        last_page: 1,
        per_page: leaveRequests.data.length || 1,
        total: leaveRequests.data.length,
    };
    const paginationLinks = leaveRequests.links || [];

    // When a specific date is selected, rows arrive pre-ordered by campaign then created_at.
    const isDateFiltered = !!filterDate;
    const groupedRequests = useMemo(() => {
        if (!isDateFiltered) return [];
        const groups: { campaign: string; rows: LeaveRequest[] }[] = [];
        for (const req of leaveRequests.data) {
            const campaign = req.campaign_department || 'Unassigned';
            const last = groups[groups.length - 1];
            if (last && last.campaign === campaign) {
                last.rows.push(req);
            } else {
                groups.push({ campaign, rows: [req] });
            }
        }
        return groups;
    }, [isDateFiltered, leaveRequests.data]);

    // Unified render source: date view shows campaign headers, otherwise a single flat group.
    const displayGroups = isDateFiltered
        ? groupedRequests.map((g) => ({ ...g, showHeader: true }))
        : [{ campaign: '', rows: leaveRequests.data, showHeader: false }];

    // Filter employees based on search query (from all employees list)
    const showClearFilters =
        activeTab !== 'all' ||
        selectedTypes.length > 0 ||
        selectedUserIds.length > 0 ||
        selectedCampaigns.length > 0 ||
        filterPeriod !== 'all' ||
        crossYearOnly ||
        !!filterDate;

    const buildFilterParams = React.useCallback(
        (overrideStatus?: StatusTab) => {
            const params: Record<string, string> = {};
            const status = overrideStatus ?? activeTab;
            if (status !== 'all') {
                params.status = status;
            }
            const typesParam = multiSelectToParam(selectedTypes);
            if (typesParam) {
                params.type = typesParam;
            }
            const userIdsParam = multiSelectToParam(selectedUserIds);
            if (userIdsParam) {
                params.user_id = userIdsParam;
            }
            const campaignsParam = multiSelectToParam(selectedCampaigns);
            if (campaignsParam) {
                params.campaign_department = campaignsParam;
            }
            if (filterPeriod !== 'all') {
                params.period = filterPeriod;
            }
            if (crossYearOnly) {
                params.cross_year = '1';
            }
            if (filterDate) {
                params.date = format(filterDate, 'yyyy-MM-dd');
            }
            return params;
        },
        [
            activeTab,
            selectedTypes,
            selectedUserIds,
            selectedCampaigns,
            filterPeriod,
            crossYearOnly,
            filterDate,
        ],
    );

    const requestWithFilters = (params: Record<string, string>) => {
        router.get(leaveIndexRoute().url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: () => setLastRefresh(new Date()),
        });
    };

    const handleFilter = () => {
        requestWithFilters(buildFilterParams());
    };

    const toggleCrossYear = () => {
        const next = !crossYearOnly;
        setCrossYearOnly(next);
        const params = buildFilterParams();
        if (next) {
            params.cross_year = '1';
        } else {
            delete params.cross_year;
        }
        requestWithFilters(params);
    };

    const handleManualRefresh = () => {
        requestWithFilters(buildFilterParams());
    };

    const handleDateSelect = (date?: Date) => {
        setFilterDate(date);
        const params = buildFilterParams();
        if (date) {
            params.date = format(date, 'yyyy-MM-dd');
        } else {
            delete params.date;
        }
        requestWithFilters(params);
    };

    // Auto-refresh every 30 seconds
    const isPollingRef = useRef(false);
    useEffect(() => {
        if (!autoRefreshEnabled) return;
        const interval = setInterval(() => {
            if (isPollingRef.current) return;
            isPollingRef.current = true;
            router.get(leaveIndexRoute().url, buildFilterParams(), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['leaveRequests', 'hasPendingRequests'],
                onSuccess: () => setLastRefresh(new Date()),
                onFinish: () => {
                    isPollingRef.current = false;
                },
            });
        }, 30000);

        return () => clearInterval(interval);
    }, [autoRefreshEnabled, buildFilterParams]);

    const handleTabChange = (tab: StatusTab) => {
        setActiveTab(tab);
        requestWithFilters(buildFilterParams(tab));
    };

    const clearFilters = () => {
        setActiveTab('all');
        setSelectedTypes([]);
        setSelectedUserIds([]);
        setSelectedCampaigns([]);
        setFilterPeriod('all');
        setCrossYearOnly(false);
        setFilterDate(undefined);
        requestWithFilters({});
    };

    const handleCancelRequest = (id: number) => {
        setSelectedLeaveId(id);
        cancelForm.reset();
        setShowCancelDialog(true);
    };

    const handleDeleteRequest = (id: number) => {
        setSelectedLeaveId(id);
        setShowDeleteDialog(true);
    };

    const handleRevertRequest = (id: number) => {
        setSelectedLeaveId(id);
        revertForm.reset();
        setShowRevertDialog(true);
    };

    // Super Admin can revert a denial only while the leave end date has not passed
    const canRevertRequest = (request: LeaveRequest): boolean =>
        can('leave.revert_denial') &&
        request.status === 'denied' &&
        new Date(request.end_date + 'T23:59:59') >= new Date();

    const confirmRevert = () => {
        if (!selectedLeaveId) return;

        revertForm.post(leaveRevertDenialRoute(selectedLeaveId).url, {
            onSuccess: () => {
                toast.success(
                    'Denial reverted. Leave request is pending review again.',
                );
                setShowRevertDialog(false);
                setSelectedLeaveId(null);
                revertForm.reset();
            },
            onError: (errors) => {
                if (errors.error) {
                    toast.error(errors.error);
                }
            },
        });
    };

    const confirmCancel = () => {
        if (!selectedLeaveId) return;

        cancelForm.post(leaveCancelRoute(selectedLeaveId).url, {
            onSuccess: () => {
                toast.success('Leave request cancelled successfully');
                setShowCancelDialog(false);
                setSelectedLeaveId(null);
                cancelForm.reset();
            },
            onError: (errors) => {
                if (errors.error) {
                    toast.error(errors.error);
                }
            },
        });
    };

    const confirmDelete = () => {
        if (!selectedLeaveId) return;

        router.delete(leaveDestroyRoute(selectedLeaveId).url, {
            onSuccess: () => {
                toast.success('Leave request deleted successfully');
                setShowDeleteDialog(false);
                setSelectedLeaveId(null);
            },
            onError: () => {
                toast.error('Failed to delete leave request');
            },
        });
    };

    const getStatusBadge = (
        status: string,
        adminApprovedAt: string | null,
        hrApprovedAt: string | null,
        requiresTlApproval: boolean = false,
        tlApprovedAt: string | null = null,
        tlRejected: boolean = false,
    ) => {
        const isAdminApproved = !!adminApprovedAt;
        const isHrApproved = !!hrApprovedAt;
        const isTlApproved = !!tlApprovedAt;

        // For pending status, show partial approval info
        if (status === 'pending') {
            // Check TL approval first for agent requests
            if (requiresTlApproval && !isTlApproved && !tlRejected) {
                return (
                    <Badge
                        variant="outline"
                        className="border-orange-300 bg-orange-100 text-orange-800"
                    >
                        PENDING TL
                    </Badge>
                );
            }

            if (requiresTlApproval && isTlApproved) {
                // TL approved, now waiting for Admin/HR
                if (isAdminApproved && !isHrApproved) {
                    return (
                        <div className="flex flex-col gap-1">
                            <Badge
                                variant="outline"
                                className="border-yellow-300 bg-yellow-100 text-yellow-800"
                            >
                                PENDING HR
                            </Badge>
                            <span className="flex items-center gap-1 text-xs text-green-600">
                                <CheckCircle className="h-3 w-3" /> TL & Admin ✓
                            </span>
                        </div>
                    );
                }
                if (!isAdminApproved && isHrApproved) {
                    return (
                        <div className="flex flex-col gap-1">
                            <Badge
                                variant="outline"
                                className="border-yellow-300 bg-yellow-100 text-yellow-800"
                            >
                                PENDING ADMIN
                            </Badge>
                            <span className="flex items-center gap-1 text-xs text-green-600">
                                <CheckCircle className="h-3 w-3" /> TL & HR ✓
                            </span>
                        </div>
                    );
                }
                if (!isAdminApproved && !isHrApproved) {
                    return (
                        <div className="flex flex-col gap-1">
                            <Badge
                                variant="outline"
                                className="border-yellow-300 bg-yellow-100 text-yellow-800"
                            >
                                PENDING ADMIN/HR
                            </Badge>
                            <span className="flex items-center gap-1 text-xs text-green-600">
                                <CheckCircle className="h-3 w-3" /> TL ✓
                            </span>
                        </div>
                    );
                }
            }

            // Non-TL required or regular flow
            if (isAdminApproved && !isHrApproved) {
                return (
                    <div className="flex flex-col gap-1">
                        <Badge
                            variant="outline"
                            className="border-yellow-300 bg-yellow-100 text-yellow-800"
                        >
                            PENDING HR
                        </Badge>
                        <span className="flex items-center gap-1 text-xs text-green-600">
                            <CheckCircle className="h-3 w-3" /> Admin ✓
                        </span>
                    </div>
                );
            }
            if (!isAdminApproved && isHrApproved) {
                return (
                    <div className="flex flex-col gap-1">
                        <Badge
                            variant="outline"
                            className="border-yellow-300 bg-yellow-100 text-yellow-800"
                        >
                            PENDING ADMIN
                        </Badge>
                        <span className="flex items-center gap-1 text-xs text-green-600">
                            <CheckCircle className="h-3 w-3" /> HR ✓
                        </span>
                    </div>
                );
            }
            return (
                <Badge
                    variant="outline"
                    className="border-yellow-300 bg-yellow-100 text-yellow-800"
                >
                    PENDING
                </Badge>
            );
        }

        const variants = {
            pending: 'bg-yellow-100 text-yellow-800 border-yellow-300',
            approved: 'bg-green-100 text-green-800 border-green-300',
            denied: 'bg-red-100 text-red-800 border-red-300',
            cancelled: 'bg-gray-100 text-gray-800 border-gray-300',
        };
        return (
            <Badge
                variant="outline"
                className={variants[status as keyof typeof variants]}
            >
                {status.toUpperCase()}
            </Badge>
        );
    };

    const getLeaveTypeBadge = (type: string) => {
        return <Badge variant="secondary">{type}</Badge>;
    };

    // Allow creating new leave requests even with pending requests
    // Backend now allows multiple pending requests as long as they're not duplicates

    const handleExportCredits = async () => {
        if (
            !exportYear ||
            exportYear < 2020 ||
            exportYear > new Date().getFullYear() + 1
        ) {
            toast.error('Invalid year', {
                description:
                    'Please enter a valid year between 2020 and ' +
                    (new Date().getFullYear() + 1),
            });
            return;
        }

        setIsExporting(true);
        setExportProgress({ percent: 0, status: 'Starting export...' });

        try {
            // Start export job
            const response = await fetch(
                '/form-requests/leave-requests/credits/export',
                {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN':
                            document
                                .querySelector('meta[name="csrf-token"]')
                                ?.getAttribute('content') || '',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ year: exportYear }),
                },
            );

            if (!response.ok) {
                throw new Error('Failed to start export');
            }

            const { job_id } = await response.json();

            // Poll for progress
            const pollInterval = setInterval(async () => {
                try {
                    const progressResponse = await fetch(
                        `/form-requests/leave-requests/credits/export/progress?job_id=${job_id}`,
                    );
                    if (!progressResponse.ok) {
                        throw new Error('Failed to fetch progress');
                    }

                    const progress = await progressResponse.json();
                    setExportProgress({
                        percent: progress.percent,
                        status: progress.status,
                    });

                    if (progress.finished) {
                        clearInterval(pollInterval);
                        setIsExporting(false);
                        setShowExportDialog(false);

                        if (progress.downloadUrl) {
                            toast.success('Export completed!', {
                                description:
                                    'Your file is ready. Download will start automatically.',
                            });
                            window.location.href = progress.downloadUrl;
                        }
                    }

                    if (progress.error) {
                        clearInterval(pollInterval);
                        setIsExporting(false);
                        toast.error('Export failed', {
                            description: progress.status,
                        });
                    }
                } catch {
                    clearInterval(pollInterval);
                    setIsExporting(false);
                    toast.error('Error checking export progress');
                }
            }, 2000);

            // Timeout after 5 minutes
            setTimeout(() => {
                clearInterval(pollInterval);
                setIsExporting(false);
                toast.error('Export timeout', {
                    description:
                        'The export is taking longer than expected. Please try again.',
                });
            }, 300000);
        } catch {
            setIsExporting(false);
            toast.error('Failed to export leave credits', {
                description: 'An error occurred while starting the export.',
            });
        }
    };

    /** Exports the rows matching the filters currently applied to the list. */
    const handleExportRequests = async () => {
        setRequestsExportPercent(0);

        try {
            const startResponse = await fetch(leaveExportStartRoute().url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...csrfHeaders(),
                },
                body: JSON.stringify(filters),
            });
            if (!startResponse.ok) {
                throw new Error('An error occurred while starting the export.');
            }

            const { jobId } = await startResponse.json();
            const deadline = Date.now() + 300000;

            while (Date.now() < deadline) {
                const progressResponse = await fetch(
                    leaveExportProgressRoute(jobId).url,
                    { headers: { Accept: 'application/json' } },
                );
                if (!progressResponse.ok) {
                    throw new Error('Error checking export progress.');
                }

                const progress = await progressResponse.json();
                if (progress.error) {
                    throw new Error(progress.status);
                }
                if (progress.finished && progress.downloadUrl) {
                    toast.success('Export completed!', {
                        description:
                            'Your file is ready. Download will start automatically.',
                    });
                    window.location.href = progress.downloadUrl;
                    return;
                }

                setRequestsExportPercent(progress.percent);
                await new Promise((resolve) => setTimeout(resolve, 1500));
            }

            throw new Error(
                'The export is taking longer than expected. Please try again.',
            );
        } catch (error) {
            toast.error('Failed to export leave requests', {
                description: error instanceof Error ? error.message : undefined,
            });
        } finally {
            setRequestsExportPercent(null);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <div className="relative flex h-full flex-1 flex-col gap-4 rounded-xl p-3">
                <LoadingOverlay isLoading={isPageLoading} />

                <PageHeader
                    title="Leave Requests"
                    description={
                        isAdmin
                            ? 'Manage all leave requests'
                            : 'View your leave requests'
                    }
                />

                <div className="flex flex-col gap-4">
                    <div className="flex flex-col gap-4">
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                            {showEmployeeColumn && (
                                <MultiSelectFilter
                                    options={allEmployees.map((emp) => ({
                                        label: emp.name,
                                        value: String(emp.id),
                                    }))}
                                    value={selectedUserIds}
                                    onChange={setSelectedUserIds}
                                    placeholder="All Employees"
                                    emptyMessage="No employee found."
                                    multipleSelectionLabel={(n) =>
                                        `${n} employees selected`
                                    }
                                />
                            )}

                            <MultiSelectFilter
                                options={[
                                    { label: 'Vacation Leave', value: 'VL' },
                                    { label: 'Sick Leave', value: 'SL' },
                                    { label: 'Bereavement Leave', value: 'BL' },
                                    {
                                        label: 'Solo Parent Leave',
                                        value: 'SPL',
                                    },
                                    { label: 'Leave of Absence', value: 'LOA' },
                                    {
                                        label: 'Leave due to Domestic Violence',
                                        value: 'LDV',
                                    },
                                    { label: 'Unpaid Time Off', value: 'UPTO' },
                                    { label: 'Maternity Leave', value: 'ML' },
                                    {
                                        label: 'Incomplete Workday',
                                        value: 'IW',
                                    },
                                ]}
                                value={selectedTypes}
                                onChange={setSelectedTypes}
                                placeholder="All Types"
                                emptyMessage="No type found."
                                multipleSelectionLabel={(n) =>
                                    `${n} types selected`
                                }
                            />

                            <MultiSelectFilter
                                options={(teamLeadCampaignNames?.length
                                    ? campaigns.filter((c) =>
                                        teamLeadCampaignNames.includes(c),
                                    )
                                    : campaigns
                                ).map((c) => ({ label: c, value: c }))}
                                value={selectedCampaigns}
                                onChange={setSelectedCampaigns}
                                placeholder="All Campaigns"
                                emptyMessage="No campaign found."
                                multipleSelectionLabel={(n) =>
                                    `${n} campaigns selected`
                                }
                            />

                            <Select
                                value={filterPeriod}
                                onValueChange={setFilterPeriod}
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="All Periods" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Periods
                                    </SelectItem>
                                    <SelectItem value="upcoming">
                                        Upcoming
                                    </SelectItem>
                                    <SelectItem value="this_week">
                                        This Week
                                    </SelectItem>
                                    <SelectItem value="this_month">
                                        This Month
                                    </SelectItem>
                                    <SelectItem value="past">Past</SelectItem>
                                </SelectContent>
                            </Select>

                            <Popover>
                                <PopoverTrigger asChild>
                                    <Button
                                        variant="outline"
                                        className="w-full justify-start font-normal"
                                    >
                                        <Calendar className="mr-2 h-4 w-4" />
                                        {filterDate
                                            ? format(filterDate, 'MMM d, yyyy')
                                            : 'Filter by date'}
                                    </Button>
                                </PopoverTrigger>
                                <PopoverContent
                                    className="w-auto p-0"
                                    align="start"
                                >
                                    <CalendarPicker
                                        mode="single"
                                        selected={filterDate}
                                        onSelect={handleDateSelect}
                                        autoFocus
                                    />
                                    {filterDate && (
                                        <div className="border-t p-2">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="w-full"
                                                onClick={() =>
                                                    handleDateSelect(undefined)
                                                }
                                            >
                                                Clear date
                                            </Button>
                                        </div>
                                    )}
                                </PopoverContent>
                            </Popover>
                        </div>

                        <div className="flex w-full flex-wrap gap-2 sm:justify-end">
                            <Button
                                variant="outline"
                                onClick={handleFilter}
                                className="flex-1 sm:flex-none"
                            >
                                <Filter className="mr-2 h-4 w-4" />
                                Filter
                            </Button>

                            {(crossYearCount > 0 || crossYearOnly) && (
                                <Button
                                    variant={
                                        crossYearOnly ? 'default' : 'outline'
                                    }
                                    onClick={toggleCrossYear}
                                    className="flex-1 sm:flex-none"
                                    title="Show only Vacation Leave filed for the following year"
                                >
                                    <Calendar className="mr-2 h-4 w-4" />
                                    Next-Year VL
                                    {crossYearCount > 0 && (
                                        <Badge
                                            variant="secondary"
                                            className="ml-2"
                                        >
                                            {crossYearCount}
                                        </Badge>
                                    )}
                                </Button>
                            )}

                            {showClearFilters && (
                                <Button
                                    variant="outline"
                                    onClick={clearFilters}
                                    className="flex-1 sm:flex-none"
                                >
                                    Reset
                                </Button>
                            )}

                            <div className="flex gap-2">
                                {isAdmin && (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            setShowExportDialog(true)
                                        }
                                        className="flex-1 sm:flex-none"
                                        title="Export Leave Credits"
                                    >
                                        <Download className="mr-2 h-4 w-4" />
                                        Export Credits
                                    </Button>
                                )}

                                {can('leave.view_all') && (
                                    <Button
                                        variant="outline"
                                        onClick={handleExportRequests}
                                        disabled={
                                            requestsExportPercent !== null
                                        }
                                        className="flex-1 sm:flex-none"
                                        title="Export the leave requests matching the current filters"
                                    >
                                        {requestsExportPercent !== null ? (
                                            <>
                                                <RefreshCw className="mr-2 h-4 w-4 animate-spin" />
                                                Exporting{' '}
                                                {requestsExportPercent}%
                                            </>
                                        ) : (
                                            <>
                                                <Download className="mr-2 h-4 w-4" />
                                                Export Requests
                                            </>
                                        )}
                                    </Button>
                                )}

                                <Link href="/form-requests/leave-requests/calendar">
                                    <Button
                                        variant="outline"
                                        className="flex-1 sm:flex-none"
                                        title="View Leave Calendar"
                                    >
                                        <Calendar className="mr-2 h-4 w-4" />
                                        Calendar
                                    </Button>
                                </Link>

                                <Button
                                    variant="ghost"
                                    size="icon"
                                    onClick={handleManualRefresh}
                                    title="Refresh"
                                >
                                    <RefreshCw className="h-4 w-4" />
                                </Button>
                                <Button
                                    variant={
                                        autoRefreshEnabled ? 'default' : 'ghost'
                                    }
                                    size="icon"
                                    onClick={() =>
                                        setAutoRefreshEnabled(
                                            !autoRefreshEnabled,
                                        )
                                    }
                                    title={
                                        autoRefreshEnabled
                                            ? 'Disable auto-refresh'
                                            : 'Enable auto-refresh (30s)'
                                    }
                                >
                                    {autoRefreshEnabled ? (
                                        <Pause className="h-4 w-4" />
                                    ) : (
                                        <Play className="h-4 w-4" />
                                    )}
                                </Button>
                            </div>

                            <Can permission="leave.create">
                                <Link
                                    href={leaveCreateRoute().url}
                                    className="flex-1 sm:flex-none"
                                >
                                    <Button className="w-full sm:w-auto">
                                        <Plus className="mr-2 h-4 w-4" />
                                        Request Leave
                                    </Button>
                                </Link>
                            </Can>
                        </div>
                    </div>

                    {/* Status Tabs */}
                    <div className="flex gap-1 overflow-x-auto rounded-lg border bg-muted/30 p-1">
                        {statusTabs.map(({ key, label, icon: Icon }) => (
                            <button
                                key={key}
                                onClick={() => handleTabChange(key)}
                                className={`flex shrink-0 items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-medium whitespace-nowrap transition-colors ${activeTab === key
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground'
                                    }`}
                            >
                                <Icon className="h-3.5 w-3.5" />
                                <span className="hidden sm:inline">
                                    {label}
                                </span>
                                <span
                                    className={`ml-0.5 rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${key === 'upcoming'
                                        ? 'bg-red-500 text-white'
                                        : key === 'has_absence' &&
                                            statusCounts.has_absence > 0
                                            ? 'bg-amber-500 text-white'
                                            : activeTab === key
                                                ? 'bg-primary/10 text-primary'
                                                : 'bg-muted text-muted-foreground'
                                        }`}
                                >
                                    {statusCounts[key]}
                                </span>
                            </button>
                        ))}
                    </div>

                    <div className="flex items-center justify-between text-sm">
                        <div className="text-muted-foreground">
                            Showing {leaveRequests.data.length} of{' '}
                            {paginationMeta.total} leave request
                            {paginationMeta.total === 1 ? '' : 's'}
                            {showClearFilters && ' (filtered)'}
                        </div>
                        <div className="text-xs text-muted-foreground">
                            Last updated: {lastRefresh.toLocaleTimeString()}
                        </div>
                    </div>
                </div>

                {/* Desktop Table View */}
                <div className="hidden overflow-hidden rounded-md bg-card shadow md:block">
                    {isPageLoading ? (
                        <TableSkeleton columns={8} rows={8} />
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-muted/50">
                                            {showEmployeeColumn && (
                                                <TableHead>Employee</TableHead>
                                            )}
                                            {showEmployeeColumn && (
                                                <TableHead>Campaign</TableHead>
                                            )}
                                            <TableHead>Type</TableHead>
                                            <TableHead>Period</TableHead>
                                            <TableHead>Days</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Submitted</TableHead>
                                            <TableHead className="text-right">
                                                Actions
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {leaveRequests.data.length === 0 ? (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={
                                                        showEmployeeColumn
                                                            ? 8
                                                            : 6
                                                    }
                                                    className="py-8 text-center text-muted-foreground"
                                                >
                                                    No leave requests found
                                                </TableCell>
                                            </TableRow>
                                        ) : (
                                            displayGroups.map((group) => (
                                                <React.Fragment
                                                    key={
                                                        group.campaign || 'all'
                                                    }
                                                >
                                                    {group.showHeader && (
                                                        <TableRow className="bg-muted/40 hover:bg-muted/40">
                                                            <TableCell
                                                                colSpan={
                                                                    showEmployeeColumn
                                                                        ? 8
                                                                        : 6
                                                                }
                                                                className="py-2 text-sm font-semibold"
                                                            >
                                                                {group.campaign}
                                                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                                    (
                                                                    {
                                                                        group
                                                                            .rows
                                                                            .length
                                                                    }
                                                                    )
                                                                </span>
                                                            </TableCell>
                                                        </TableRow>
                                                    )}
                                                    {group.rows.map(
                                                        (request) => (
                                                            <TableRow
                                                                key={request.id}
                                                            >
                                                                {showEmployeeColumn && (
                                                                    <TableCell className="font-medium">
                                                                        {
                                                                            request
                                                                                .user
                                                                                .name
                                                                        }
                                                                    </TableCell>
                                                                )}
                                                                {showEmployeeColumn && (
                                                                    <TableCell className="text-sm">
                                                                        {
                                                                            request.campaign_department
                                                                        }
                                                                    </TableCell>
                                                                )}
                                                                <TableCell>
                                                                    <div className="flex items-center gap-1.5">
                                                                        {getLeaveTypeBadge(
                                                                            request.leave_type,
                                                                        )}
                                                                        {isCrossYearRequest(
                                                                            request,
                                                                        ) && (
                                                                                <Badge
                                                                                    variant="outline"
                                                                                    className="border-amber-500 text-amber-600 dark:text-amber-400"
                                                                                    title={`Filed ${request.credits_year ?? getYear(parseISO(request.created_at))} for ${getYear(parseISO(request.start_date))} (uses ${request.credits_year ?? getYear(parseISO(request.created_at))} credits)`}
                                                                                >
                                                                                    {request.credits_year ??
                                                                                        getYear(
                                                                                            parseISO(
                                                                                                request.created_at,
                                                                                            ),
                                                                                        )}{' '}
                                                                                    credits
                                                                                </Badge>
                                                                            )}
                                                                    </div>
                                                                </TableCell>
                                                                <TableCell className="whitespace-nowrap">
                                                                    {(() => {
                                                                        const start =
                                                                            parseISO(
                                                                                request.start_date,
                                                                            );
                                                                        const end =
                                                                            parseISO(
                                                                                request.end_date,
                                                                            );
                                                                        return getYear(
                                                                            start,
                                                                        ) ===
                                                                            getYear(
                                                                                end,
                                                                            )
                                                                            ? `${format(start, 'MMM dd')} - ${format(end, 'MMM dd, yyyy')}`
                                                                            : `${format(start, 'MMM dd, yyyy')} - ${format(end, 'MMM dd, yyyy')}`;
                                                                    })()}
                                                                </TableCell>
                                                                <TableCell>
                                                                    {request.has_partial_denial &&
                                                                        request.approved_days !==
                                                                        null ? (
                                                                        <span
                                                                            className="text-orange-600"
                                                                            title={`${formatLeaveDays(request.approved_days)} of ${formatLeaveDays(request.days_requested)} approved`}
                                                                        >
                                                                            {formatLeaveDays(
                                                                                request.approved_days,
                                                                            )}
                                                                            <span className="ml-1 text-xs text-muted-foreground">
                                                                                (partial)
                                                                            </span>
                                                                        </span>
                                                                    ) : (
                                                                        formatLeaveDays(
                                                                            request.days_requested,
                                                                        )
                                                                    )}
                                                                </TableCell>
                                                                <TableCell>
                                                                    <div className="flex flex-col items-start gap-1">
                                                                        {getStatusBadge(
                                                                            request.status,
                                                                            request.admin_approved_at,
                                                                            request.hr_approved_at,
                                                                            request.requires_tl_approval,
                                                                            request.tl_approved_at,
                                                                            request.tl_rejected,
                                                                        )}
                                                                        <AbsenceBadge
                                                                            dates={
                                                                                request.recent_absence_dates
                                                                            }
                                                                        />
                                                                    </div>
                                                                </TableCell>
                                                                <TableCell className="text-sm text-muted-foreground">
                                                                    {format(
                                                                        parseISO(
                                                                            request.created_at,
                                                                        ),
                                                                        'MMM d, yyyy',
                                                                    )}
                                                                </TableCell>
                                                                <TableCell className="text-right">
                                                                    <div className="flex justify-end gap-2">
                                                                        <Link
                                                                            href={
                                                                                leaveShowRoute(
                                                                                    request.id,
                                                                                )
                                                                                    .url
                                                                            }
                                                                        >
                                                                            <Button
                                                                                size="icon"
                                                                                variant="outline"
                                                                                title="View Details"
                                                                            >
                                                                                <Eye className="h-4 w-4" />
                                                                            </Button>
                                                                        </Link>
                                                                        {/* Medical/Supporting Document Button - any leave type with an uploaded document */}
                                                                        {((request.documents_count ??
                                                                            0) >
                                                                            0 ||
                                                                            request.medical_cert_path) &&
                                                                            (auth
                                                                                .user
                                                                                .id ===
                                                                                request
                                                                                    .user
                                                                                    .id ||
                                                                                isAdmin ||
                                                                                isTeamLead) && (
                                                                                <Link
                                                                                    href={
                                                                                        leaveShowRoute(
                                                                                            request.id,
                                                                                        )
                                                                                            .url
                                                                                    }
                                                                                >
                                                                                    <Button
                                                                                        size="icon"
                                                                                        variant="outline"
                                                                                        title={`View ${request.leave_type === 'SL' ? 'Medical Certificate' : request.leave_type === 'BL' ? 'Death Certificate' : 'Supporting Document'}`}
                                                                                        className="border-green-300 text-green-600 hover:text-green-700"
                                                                                    >
                                                                                        <FileImage className="h-4 w-4" />
                                                                                    </Button>
                                                                                </Link>
                                                                            )}
                                                                        {request.status ===
                                                                            'pending' &&
                                                                            (((auth
                                                                                .user
                                                                                .id ===
                                                                                request
                                                                                    .user
                                                                                    .id ||
                                                                                isTeamLead) &&
                                                                                !request.hr_approved_at &&
                                                                                !request.admin_approved_at) ||
                                                                                can(
                                                                                    'leave.edit',
                                                                                )) && (
                                                                                <Link
                                                                                    href={
                                                                                        leaveEditRoute(
                                                                                            {
                                                                                                leaveRequest:
                                                                                                    request.id,
                                                                                            },
                                                                                        )
                                                                                            .url
                                                                                    }
                                                                                >
                                                                                    <Button
                                                                                        size="icon"
                                                                                        variant="outline"
                                                                                        title="Edit Request"
                                                                                    >
                                                                                        <Pencil className="h-4 w-4" />
                                                                                    </Button>
                                                                                </Link>
                                                                            )}
                                                                        {(request.status ===
                                                                            'pending' ||
                                                                            (request.status ===
                                                                                'approved' &&
                                                                                (request.has_partial_denial ||
                                                                                    new Date(
                                                                                        request.start_date +
                                                                                        'T00:00:00',
                                                                                    ) >
                                                                                    new Date()))) &&
                                                                            auth
                                                                                .user
                                                                                .id ===
                                                                            request
                                                                                .user
                                                                                .id && (
                                                                                <Button
                                                                                    size="icon"
                                                                                    variant="outline"
                                                                                    onClick={() =>
                                                                                        handleCancelRequest(
                                                                                            request.id,
                                                                                        )
                                                                                    }
                                                                                    title="Cancel Request"
                                                                                    className="border-orange-300 text-orange-600 hover:text-orange-700"
                                                                                >
                                                                                    <Ban className="h-4 w-4" />
                                                                                </Button>
                                                                            )}
                                                                        {can(
                                                                            'leave.cancel',
                                                                        ) &&
                                                                            auth
                                                                                .user
                                                                                .id !==
                                                                            request
                                                                                .user
                                                                                .id &&
                                                                            (request.status ===
                                                                                'pending' ||
                                                                                (request.status ===
                                                                                    'approved' &&
                                                                                    new Date(
                                                                                        request.end_date +
                                                                                        'T23:59:59',
                                                                                    ) >=
                                                                                    new Date())) && (
                                                                                <Button
                                                                                    size="icon"
                                                                                    variant="outline"
                                                                                    onClick={() =>
                                                                                        handleCancelRequest(
                                                                                            request.id,
                                                                                        )
                                                                                    }
                                                                                    title="Cancel Request"
                                                                                    className="border-red-300 text-red-600 hover:text-red-700"
                                                                                >
                                                                                    <Ban className="h-4 w-4" />
                                                                                </Button>
                                                                            )}
                                                                        {canRevertRequest(
                                                                            request,
                                                                        ) && (
                                                                                <Button
                                                                                    size="icon"
                                                                                    variant="outline"
                                                                                    onClick={() =>
                                                                                        handleRevertRequest(
                                                                                            request.id,
                                                                                        )
                                                                                    }
                                                                                    title="Revert Denial"
                                                                                    className="border-amber-300 text-amber-600 hover:text-amber-700"
                                                                                >
                                                                                    <RotateCcw className="h-4 w-4" />
                                                                                </Button>
                                                                            )}
                                                                        {(can(
                                                                            'leave.delete',
                                                                        ) ||
                                                                            (auth
                                                                                .user
                                                                                .id ===
                                                                                request
                                                                                    .user
                                                                                    .id &&
                                                                                (request.status ===
                                                                                    'cancelled' ||
                                                                                    request.status ===
                                                                                    'denied'))) && (
                                                                                <Button
                                                                                    size="icon"
                                                                                    variant="outline"
                                                                                    onClick={() =>
                                                                                        handleDeleteRequest(
                                                                                            request.id,
                                                                                        )
                                                                                    }
                                                                                    title="Delete Request"
                                                                                    className="border-red-300 text-red-600 hover:text-red-700"
                                                                                >
                                                                                    <Trash2 className="h-4 w-4" />
                                                                                </Button>
                                                                            )}
                                                                    </div>
                                                                </TableCell>
                                                            </TableRow>
                                                        ),
                                                    )}
                                                </React.Fragment>
                                            ))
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
                    {leaveRequests.data.length === 0 ? (
                        <div className="rounded-lg border bg-card py-12 text-center text-muted-foreground">
                            No leave requests found
                        </div>
                    ) : (
                        displayGroups.map((group) => (
                            <React.Fragment key={group.campaign || 'all'}>
                                {group.showHeader && (
                                    <div className="flex items-center gap-2 px-1 pt-2 text-sm font-semibold">
                                        {group.campaign}
                                        <span className="text-xs font-normal text-muted-foreground">
                                            ({group.rows.length})
                                        </span>
                                    </div>
                                )}
                                {group.rows.map((request) => (
                                    <div
                                        key={request.id}
                                        className="space-y-3 rounded-lg border bg-card p-4 shadow-sm"
                                    >
                                        <div className="flex items-start justify-between">
                                            <div>
                                                {showEmployeeColumn && (
                                                    <div className="text-lg font-semibold">
                                                        {request.user.name}
                                                    </div>
                                                )}
                                                <div className="mt-1 flex items-center gap-2">
                                                    {getLeaveTypeBadge(
                                                        request.leave_type,
                                                    )}
                                                    {isCrossYearRequest(
                                                        request,
                                                    ) && (
                                                            <Badge
                                                                variant="outline"
                                                                className="border-amber-500 text-amber-600 dark:text-amber-400"
                                                                title={`Filed ${request.credits_year ?? getYear(parseISO(request.created_at))} for ${getYear(parseISO(request.start_date))} (uses ${request.credits_year ?? getYear(parseISO(request.created_at))} credits)`}
                                                            >
                                                                {request.credits_year ??
                                                                    getYear(
                                                                        parseISO(
                                                                            request.created_at,
                                                                        ),
                                                                    )}{' '}
                                                                credits
                                                            </Badge>
                                                        )}
                                                </div>
                                            </div>
                                            <div className="flex flex-col items-end gap-1">
                                                {getStatusBadge(
                                                    request.status,
                                                    request.admin_approved_at,
                                                    request.hr_approved_at,
                                                    request.requires_tl_approval,
                                                    request.tl_approved_at,
                                                    request.tl_rejected,
                                                )}
                                                <AbsenceBadge
                                                    dates={
                                                        request.recent_absence_dates
                                                    }
                                                    showDates
                                                />
                                            </div>
                                        </div>

                                        <div className="space-y-2 text-sm">
                                            {showEmployeeColumn && (
                                                <div className="flex justify-between">
                                                    <span className="text-muted-foreground">
                                                        Campaign:
                                                    </span>
                                                    <span className="font-medium">
                                                        {
                                                            request.campaign_department
                                                        }
                                                    </span>
                                                </div>
                                            )}
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    Period:
                                                </span>
                                                <span className="font-medium">
                                                    {(() => {
                                                        const start = parseISO(
                                                            request.start_date,
                                                        );
                                                        const end = parseISO(
                                                            request.end_date,
                                                        );
                                                        return getYear(
                                                            start,
                                                        ) === getYear(end)
                                                            ? `${format(start, 'MMM dd')} - ${format(end, 'MMM dd, yyyy')}`
                                                            : `${format(start, 'MMM dd, yyyy')} - ${format(end, 'MMM dd, yyyy')}`;
                                                    })()}
                                                </span>
                                            </div>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">
                                                    {request.has_partial_denial
                                                        ? 'Days Approved:'
                                                        : 'Days Requested:'}
                                                </span>
                                                {request.has_partial_denial &&
                                                    request.approved_days !==
                                                    null ? (
                                                    <span className="font-medium text-orange-600">
                                                        {formatLeaveDays(
                                                            request.approved_days,
                                                        )}{' '}
                                                        of{' '}
                                                        {formatLeaveDays(
                                                            request.days_requested,
                                                        )}
                                                    </span>
                                                ) : (
                                                    <span className="font-medium">
                                                        {formatLeaveDays(
                                                            request.days_requested,
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                            <div className="pt-1 text-xs text-muted-foreground">
                                                Submitted:{' '}
                                                {format(
                                                    parseISO(
                                                        request.created_at,
                                                    ),
                                                    'MMM d, yyyy',
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap gap-2 border-t pt-2">
                                            <Link
                                                href={
                                                    leaveShowRoute(request.id)
                                                        .url
                                                }
                                                className="flex-1"
                                            >
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="w-full"
                                                >
                                                    <Eye className="mr-2 h-4 w-4" />
                                                    View
                                                </Button>
                                            </Link>
                                            {/* Medical/Supporting Document Button - Mobile - any leave type with an uploaded document */}
                                            {((request.documents_count ?? 0) >
                                                0 ||
                                                request.medical_cert_path) &&
                                                (auth.user.id ===
                                                    request.user.id ||
                                                    isAdmin ||
                                                    isTeamLead) && (
                                                    <Link
                                                        href={
                                                            leaveShowRoute(
                                                                request.id,
                                                            ).url
                                                        }
                                                        className="flex-1"
                                                    >
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="w-full"
                                                        >
                                                            <FileImage className="mr-2 h-4 w-4 text-green-600" />
                                                            {request.leave_type ===
                                                                'SL'
                                                                ? 'Med Cert'
                                                                : request.leave_type ===
                                                                    'BL'
                                                                    ? 'Death Cert'
                                                                    : 'Document'}
                                                        </Button>
                                                    </Link>
                                                )}
                                            {request.status === 'pending' &&
                                                (((auth.user.id ===
                                                    request.user.id ||
                                                    isTeamLead) &&
                                                    !request.hr_approved_at &&
                                                    !request.admin_approved_at) ||
                                                    can('leave.edit')) && (
                                                    <Link
                                                        href={
                                                            leaveEditRoute({
                                                                leaveRequest:
                                                                    request.id,
                                                            }).url
                                                        }
                                                        className="flex-1"
                                                    >
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="w-full"
                                                        >
                                                            <Pencil className="mr-2 h-4 w-4" />
                                                            Edit
                                                        </Button>
                                                    </Link>
                                                )}
                                            {(request.status === 'pending' ||
                                                (request.status ===
                                                    'approved' &&
                                                    (request.has_partial_denial ||
                                                        new Date(
                                                            request.start_date +
                                                            'T00:00:00',
                                                        ) > new Date()))) &&
                                                auth.user.id ===
                                                request.user.id && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            handleCancelRequest(
                                                                request.id,
                                                            )
                                                        }
                                                        className="flex-1 border-orange-300 text-orange-600 hover:text-orange-700"
                                                    >
                                                        <Ban className="mr-2 h-4 w-4" />
                                                        Cancel
                                                    </Button>
                                                )}
                                            {can('leave.cancel') &&
                                                auth.user.id !==
                                                request.user.id &&
                                                (request.status === 'pending' ||
                                                    (request.status ===
                                                        'approved' &&
                                                        new Date(
                                                            request.end_date +
                                                            'T23:59:59',
                                                        ) >= new Date())) && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            handleCancelRequest(
                                                                request.id,
                                                            )
                                                        }
                                                        className="flex-1 border-red-300 text-red-600 hover:text-red-700"
                                                    >
                                                        <Ban className="mr-2 h-4 w-4" />
                                                        Cancel
                                                    </Button>
                                                )}
                                            {canRevertRequest(request) && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        handleRevertRequest(
                                                            request.id,
                                                        )
                                                    }
                                                    className="flex-1 border-amber-300 text-amber-600 hover:text-amber-700"
                                                >
                                                    <RotateCcw className="mr-2 h-4 w-4" />
                                                    Revert
                                                </Button>
                                            )}
                                            {(can('leave.delete') ||
                                                (auth.user.id ===
                                                    request.user.id &&
                                                    (request.status ===
                                                        'cancelled' ||
                                                        request.status ===
                                                        'denied'))) && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            handleDeleteRequest(
                                                                request.id,
                                                            )
                                                        }
                                                        className="flex-1 border-red-300 text-red-600 hover:text-red-700"
                                                    >
                                                        <Trash2 className="mr-2 h-4 w-4" />
                                                        Delete
                                                    </Button>
                                                )}
                                        </div>
                                    </div>
                                ))}
                            </React.Fragment>
                        ))
                    )}

                    {paginationLinks.length > 0 && (
                        <div className="flex justify-center pt-4">
                            <PaginationNav links={paginationLinks} />
                        </div>
                    )}
                </div>
            </div>

            {/* Cancel Confirmation Dialog */}
            <Dialog
                open={showCancelDialog}
                onOpenChange={(open) => {
                    setShowCancelDialog(open);
                    if (!open) {
                        setSelectedLeaveId(null);
                        cancelForm.reset();
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancel Leave Request</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to cancel this leave request?
                            This action cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="index-cancel-reason">
                            Reason for cancellation{' '}
                            <span className="text-red-500">*</span>
                        </Label>
                        <Textarea
                            id="index-cancel-reason"
                            placeholder="Please provide a reason for cancelling this leave request..."
                            value={cancelForm.data.cancellation_reason}
                            onChange={(e) =>
                                cancelForm.setData(
                                    'cancellation_reason',
                                    e.target.value,
                                )
                            }
                            rows={3}
                        />
                        {cancelForm.errors.cancellation_reason && (
                            <p className="text-sm text-red-500">
                                {cancelForm.errors.cancellation_reason}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => {
                                setShowCancelDialog(false);
                                setSelectedLeaveId(null);
                                cancelForm.reset();
                            }}
                        >
                            No, Keep It
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={confirmCancel}
                            disabled={
                                cancelForm.processing ||
                                !cancelForm.data.cancellation_reason.trim()
                            }
                        >
                            {cancelForm.processing
                                ? 'Cancelling...'
                                : 'Yes, Cancel Request'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Revert Denial Dialog (Super Admin) */}
            <Dialog
                open={showRevertDialog}
                onOpenChange={(open) => {
                    setShowRevertDialog(open);
                    if (!open) {
                        setSelectedLeaveId(null);
                        revertForm.reset();
                    }
                }}
            >
                <DialogContent className="max-w-[90vw] sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <RotateCcw className="h-5 w-5 text-amber-600" />
                            Revert Denial
                        </DialogTitle>
                        <DialogDescription>
                            This will undo the denial and return the leave
                            request to pending so it can be reviewed again. The
                            employee and the original reviewer will be notified.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="index-revert-reason">
                            Reason for revert{' '}
                            <span className="font-normal text-muted-foreground">
                                (optional)
                            </span>
                        </Label>
                        <Textarea
                            id="index-revert-reason"
                            placeholder="Why is this denial being reverted?"
                            value={revertForm.data.revert_reason}
                            onChange={(e) =>
                                revertForm.setData(
                                    'revert_reason',
                                    e.target.value,
                                )
                            }
                            rows={3}
                            maxLength={1000}
                        />
                        {revertForm.errors.revert_reason && (
                            <p className="text-sm text-red-500">
                                {revertForm.errors.revert_reason}
                            </p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => {
                                setShowRevertDialog(false);
                                setSelectedLeaveId(null);
                                revertForm.reset();
                            }}
                        >
                            Keep Denied
                        </Button>
                        <Button
                            className="bg-amber-600 text-white hover:bg-amber-700"
                            onClick={confirmRevert}
                            disabled={revertForm.processing}
                        >
                            {revertForm.processing
                                ? 'Reverting...'
                                : 'Revert to Pending'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation Dialog */}
            <AlertDialog
                open={showDeleteDialog}
                onOpenChange={setShowDeleteDialog}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Delete Leave Request
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to permanently delete this
                            leave request? This action cannot be undone and will
                            remove all associated data.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    {(() => {
                        const selectedRequest = selectedLeaveId
                            ? leaveRequests.data.find(
                                (r) => r.id === selectedLeaveId,
                            )
                            : null;
                        if (
                            selectedRequest &&
                            selectedRequest.status === 'approved'
                        ) {
                            return (
                                <div className="rounded-md border border-amber-300 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-950">
                                    <div className="flex items-start gap-2">
                                        <AlertTriangle className="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600" />
                                        <div className="text-sm text-amber-800 dark:text-amber-200">
                                            <p className="font-semibold">
                                                Leave credits will NOT be
                                                restored.
                                            </p>
                                            <p className="mt-1">
                                                Deleting does not restore
                                                deducted leave credits or
                                                rollback attendance records. If
                                                you need credits restored,
                                                cancel the leave request first,
                                                then delete it.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            );
                        }
                        return null;
                    })()}
                    <AlertDialogFooter>
                        <AlertDialogCancel
                            onClick={() => setSelectedLeaveId(null)}
                        >
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            onClick={confirmDelete}
                            className="bg-red-600 hover:bg-red-700"
                        >
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            {/* Export Credits Dialog */}
            <Dialog open={showExportDialog} onOpenChange={setShowExportDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Export Leave Credits Summary</DialogTitle>
                        <DialogDescription>
                            Export a summary of all employee leave credits for a
                            specific year. This will generate an Excel file with
                            total earned, used, and balance for each employee.
                        </DialogDescription>
                    </DialogHeader>

                    {!isExporting ? (
                        <div className="space-y-4 py-4">
                            <div className="space-y-2">
                                <Label htmlFor="exportYear">Year</Label>
                                <Input
                                    id="exportYear"
                                    type="number"
                                    min={2020}
                                    max={new Date().getFullYear() + 1}
                                    value={exportYear}
                                    onChange={(e) =>
                                        setExportYear(parseInt(e.target.value))
                                    }
                                    placeholder="Enter year (e.g., 2024)"
                                />
                                <p className="text-xs text-muted-foreground">
                                    Default is last year (
                                    {new Date().getFullYear() - 1}). Credits
                                    reset annually and don't carry over.
                                </p>
                            </div>
                        </div>
                    ) : (
                        <div className="space-y-4 py-6">
                            <div className="space-y-2">
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">
                                        Progress
                                    </span>
                                    <span className="font-medium">
                                        {exportProgress.percent}%
                                    </span>
                                </div>
                                <Progress
                                    value={exportProgress.percent}
                                    className="h-2"
                                />
                                <p className="text-sm text-muted-foreground">
                                    {exportProgress.status}
                                </p>
                            </div>
                        </div>
                    )}

                    <DialogFooter>
                        {!isExporting ? (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setShowExportDialog(false)}
                                >
                                    Cancel
                                </Button>
                                <Button onClick={handleExportCredits}>
                                    <Download className="mr-2 h-4 w-4" />
                                    Export
                                </Button>
                            </>
                        ) : (
                            <Button variant="outline" disabled>
                                Exporting...
                            </Button>
                        )}
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
