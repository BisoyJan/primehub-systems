import { LoadingOverlay } from '@/components/LoadingOverlay';
import { PageHeader } from '@/components/PageHeader';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useFlashMessage, usePageLoading, usePageMeta } from '@/hooks';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { format, parseISO } from 'date-fns';
import {
    ArrowLeft,
    Calendar,
    ChevronLeft,
    ChevronRight,
    Columns,
    LayoutGrid,
    UserX,
} from 'lucide-react';
import React, { useMemo, useState } from 'react';

interface Leave {
    id: number;
    user_id: number;
    user_name: string;
    user_role: string;
    campaign_name: string;
    leave_type: string;
    start_date: string;
    end_date: string;
    days_requested: number;
    reason: string;
    status: string;
    requested_at: string;
    /** Whole-day absences within 30 days before the leave start date. */
    recent_absence_dates?: string[];
}

interface Campaign {
    id: number;
    name: string;
}

interface PageProps {
    leaves: Leave[];
    campaigns: Campaign[] | null;
    teamLeadCampaignIds?: number[];
    filters: {
        month: string;
        campaign_id: string | null;
        leave_type: string | null;
        status: string | null;
        view_mode: 'single' | 'multi';
    };
    isRestrictedRole: boolean;
    [key: string]: unknown;
}

const leaveTypes = [
    { value: 'VL', label: 'Vacation Leave' },
    { value: 'SL', label: 'Sick Leave' },
    { value: 'BL', label: 'Bereavement Leave' },
    { value: 'SPL', label: 'Solo Parent Leave' },
    { value: 'LOA', label: 'Leave of Absence' },
    { value: 'LDV', label: 'Leave due to Domestic Violence' },
    { value: 'UPTO', label: 'Unpaid Time Off' },
    { value: 'ML', label: 'Maternity Leave' },
    { value: 'IW', label: 'Incomplete Workday' },
];

const leaveTypeColors: Record<string, string> = {
    VL: 'bg-blue-500',
    SL: 'bg-red-500',
    BL: 'bg-gray-500',
    SPL: 'bg-teal-500',
    LOA: 'bg-amber-500',
    LDV: 'bg-indigo-500',
    UPTO: 'bg-orange-500',
    ML: 'bg-pink-500',
    IW: 'bg-lime-500',
};

export default function LeaveCalendar() {
    const {
        leaves,
        campaigns,
        teamLeadCampaignIds,
        filters,
        isRestrictedRole,
    } = usePage<PageProps>().props;
    const [hoveredLeaveId, setHoveredLeaveId] = useState<number | null>(null);
    const [selectedDate, setSelectedDate] = useState<string | null>(null);

    const { title, breadcrumbs } = usePageMeta({
        title: 'Leave Calendar',
        breadcrumbs: [
            { title: 'Leave Requests', href: '/form-requests/leave-requests' },
            { title: 'Calendar', href: '' },
        ],
    });

    useFlashMessage();
    const isPageLoading = usePageLoading();

    const renderLeaveItem = (leave: Leave) => {
        const content = (
            <>
                <div className="mb-1 flex items-start justify-between gap-2">
                    <div>
                        <span className="font-medium">{leave.user_name}</span>
                        <div className="text-xs text-muted-foreground">
                            {leave.campaign_name}
                        </div>
                    </div>
                    <div className="flex flex-col items-end gap-1">
                        <Badge
                            variant="outline"
                            className={`shrink-0 border-0 text-xs text-white ${leaveTypeColors[leave.leave_type] || 'bg-gray-500'}`}
                        >
                            {leave.leave_type}
                        </Badge>
                        <Badge
                            variant="outline"
                            className={`shrink-0 border-0 text-xs text-white ${leave.status === 'approved' ? 'bg-green-500' : 'bg-yellow-500'}`}
                        >
                            {leave.status === 'approved'
                                ? 'Approved'
                                : 'Pending'}
                        </Badge>
                        {!!leave.recent_absence_dates?.length && (
                            <Badge
                                variant="outline"
                                className="shrink-0 gap-1 border-rose-300 bg-rose-100 text-xs text-rose-800"
                                title={`Whole-day absence within 30 days before this leave: ${leave.recent_absence_dates
                                    .map((date) =>
                                        format(parseISO(date), 'MMM d, yyyy'),
                                    )
                                    .join(', ')}`}
                            >
                                <UserX className="h-3 w-3" />
                                Absence
                            </Badge>
                        )}
                    </div>
                </div>
                <div className="text-xs text-muted-foreground">
                    {Number(leave.days_requested) === 1
                        ? `${format(parseISO(leave.start_date), 'MMM d')} (1 day)`
                        : `${format(parseISO(leave.start_date), 'MMM d')} - ${format(parseISO(leave.end_date), 'MMM d')} (${Math.round(Number(leave.days_requested))} days)`}
                </div>
                <div className="text-xs text-muted-foreground">
                    Requested:{' '}
                    {format(
                        parseISO(leave.requested_at),
                        'MMM d, yyyy, h:mm a',
                    )}
                </div>
                {!isRestrictedRole && leave.reason && (
                    <div className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                        {leave.reason}
                    </div>
                )}
            </>
        );

        if (isRestrictedRole) {
            return (
                <div
                    key={leave.id}
                    className={`block rounded-lg border p-3 text-sm ${hoveredLeaveId === leave.id ? 'border-primary bg-accent' : ''}`}
                    onMouseEnter={() => setHoveredLeaveId(leave.id)}
                    onMouseLeave={() => setHoveredLeaveId(null)}
                >
                    {content}
                </div>
            );
        }

        return (
            <a
                key={leave.id}
                href={`/form-requests/leave-requests/${leave.id}`}
                target="_blank"
                rel="noopener noreferrer"
                className={`block cursor-pointer rounded-lg border p-3 text-sm transition-colors ${hoveredLeaveId === leave.id ? 'border-primary bg-accent' : 'hover:bg-accent/50'}`}
                onMouseEnter={() => setHoveredLeaveId(leave.id)}
                onMouseLeave={() => setHoveredLeaveId(null)}
            >
                {content}
            </a>
        );
    };

    // Parse current month
    const currentMonth = useMemo(() => {
        const [year, month] = filters.month.split('-').map(Number);
        return new Date(year, month - 1, 1);
    }, [filters.month]);

    // Leaves covering the selected calendar date (YYYY-MM-DD strings compare lexicographically).
    const displayedLeaves = useMemo(() => {
        if (!selectedDate) return leaves;
        return leaves.filter((leave) => {
            const start = leave.start_date.split('T')[0];
            const end = leave.end_date.split('T')[0];
            return start <= selectedDate && selectedDate <= end;
        });
    }, [leaves, selectedDate]);

    // When a date is selected, group by campaign and order first-come-first-serve within each group.
    const displayGroups = useMemo(() => {
        if (!selectedDate) {
            return [{ campaign: '', showHeader: false, rows: displayedLeaves }];
        }
        const sorted = [...displayedLeaves].sort((a, b) =>
            a.campaign_name !== b.campaign_name
                ? a.campaign_name.localeCompare(b.campaign_name)
                : a.requested_at.localeCompare(b.requested_at),
        );
        const groups: {
            campaign: string;
            showHeader: boolean;
            rows: Leave[];
        }[] = [];
        for (const leave of sorted) {
            const last = groups[groups.length - 1];
            if (last && last.campaign === leave.campaign_name) {
                last.rows.push(leave);
            } else {
                groups.push({
                    campaign: leave.campaign_name,
                    showHeader: true,
                    rows: [leave],
                });
            }
        }
        return groups;
    }, [displayedLeaves, selectedDate]);

    const handleFilterChange = (key: string, value: string | null) => {
        router.get(
            '/form-requests/leave-requests/calendar',
            {
                ...filters,
                [key]: value === 'all' ? null : value,
            },
            {
                preserveState: true,
                preserveScroll: true,
            },
        );
    };

    const handleMonthChange = (direction: 'prev' | 'next') => {
        const newDate = new Date(currentMonth);
        if (direction === 'prev') {
            newDate.setMonth(newDate.getMonth() - 1);
        } else {
            newDate.setMonth(newDate.getMonth() + 1);
        }
        const newMonth = `${newDate.getFullYear()}-${String(newDate.getMonth() + 1).padStart(2, '0')}`;
        handleFilterChange('month', newMonth);
    };

    const handleToday = () => {
        const today = new Date();
        const newMonth = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}`;
        handleFilterChange('month', newMonth);
    };

    // Get months to display based on view mode
    const monthsToDisplay = useMemo(() => {
        if (filters.view_mode === 'multi') {
            const prevMonth = new Date(currentMonth);
            prevMonth.setMonth(prevMonth.getMonth() - 1);
            const nextMonth = new Date(currentMonth);
            nextMonth.setMonth(nextMonth.getMonth() + 1);
            return [prevMonth, currentMonth, nextMonth];
        }
        return [currentMonth];
    }, [currentMonth, filters.view_mode]);

    // Helper to format date as YYYY-MM-DD
    const formatDateKey = (date: Date) => {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    };

    // Render a single month calendar
    const renderMonth = (monthDate: Date, isCompact: boolean = false) => {
        const today = new Date();
        const year = monthDate.getFullYear();
        const month = monthDate.getMonth();
        const firstDay = new Date(year, month, 1);
        const lastDay = new Date(year, month + 1, 0);
        const daysInMonth = lastDay.getDate();
        const startingDayOfWeek = firstDay.getDay();

        // Get leaves by date for this month
        const leavesByDate: Record<string, Leave[]> = {};
        leaves.forEach((leave) => {
            const startStr = leave.start_date.split('T')[0];
            const endStr = leave.end_date.split('T')[0];
            const [sy, sm, sd] = startStr.split('-').map(Number);
            const [ey, em, ed] = endStr.split('-').map(Number);
            const start = new Date(sy, sm - 1, sd);
            const end = new Date(ey, em - 1, ed);

            const effectiveStart = start < firstDay ? firstDay : start;
            const effectiveEnd = end > lastDay ? lastDay : end;

            const currentDate = new Date(effectiveStart);
            while (currentDate <= effectiveEnd) {
                const dateKey = formatDateKey(currentDate);
                if (!leavesByDate[dateKey]) {
                    leavesByDate[dateKey] = [];
                }
                leavesByDate[dateKey].push(leave);
                currentDate.setDate(currentDate.getDate() + 1);
            }
        });

        const dayNames = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];

        return (
            <div className={`space-y-2 ${isCompact ? '' : 'p-4'}`}>
                {/* Month header */}
                <div className="mb-2 text-center text-sm font-semibold">
                    {monthDate.toLocaleDateString('en-US', {
                        month: 'long',
                        year: 'numeric',
                    })}
                </div>
                {/* Day names */}
                <div className="grid grid-cols-7 gap-1">
                    {dayNames.map((day, idx) => (
                        <div
                            key={idx}
                            className="p-0.5 text-center text-xs font-medium text-muted-foreground"
                        >
                            {day}
                        </div>
                    ))}
                </div>
                {/* Calendar days */}
                <div className="grid grid-cols-7 gap-1">
                    {/* Empty cells */}
                    {Array.from({ length: startingDayOfWeek }).map((_, i) => (
                        <div
                            key={`empty-${i}`}
                            className={
                                isCompact ? 'aspect-square' : 'aspect-square'
                            }
                        />
                    ))}
                    {/* Actual days */}
                    {Array.from({ length: daysInMonth }).map((_, i) => {
                        const day = i + 1;
                        const dateKey = formatDateKey(
                            new Date(year, month, day),
                        );
                        const leavesOnDay = leavesByDate[dateKey] || [];
                        const isToday =
                            day === today.getDate() &&
                            month === today.getMonth() &&
                            year === today.getFullYear();
                        const hasLeaves = leavesOnDay.length > 0;
                        const isHoveredLeaveDay =
                            hoveredLeaveId !== null &&
                            leavesOnDay.some((l) => l.id === hoveredLeaveId);

                        // Count approved vs pending
                        const approvedCount = leavesOnDay.filter(
                            (l) => l.status === 'approved',
                        ).length;
                        const pendingCount = leavesOnDay.filter(
                            (l) => l.status === 'pending',
                        ).length;
                        const hasApprovedLeaves = approvedCount > 0;
                        const hasPendingLeaves = pendingCount > 0;

                        return (
                            <div
                                key={day}
                                onClick={() =>
                                    setSelectedDate((prev) =>
                                        prev === dateKey ? null : dateKey,
                                    )
                                }
                                className={` ${isCompact ? 'aspect-square p-0.5' : 'aspect-square p-1'} relative flex cursor-pointer items-center justify-center rounded text-xs transition-all duration-150 select-none ${hasApprovedLeaves ? 'bg-green-500 font-semibold text-white dark:bg-green-600' : ''} ${hasPendingLeaves && !hasApprovedLeaves ? 'bg-yellow-500 font-semibold text-white dark:bg-yellow-600' : ''} ${hasApprovedLeaves && hasPendingLeaves ? 'bg-gradient-to-br from-green-500 to-yellow-500 font-semibold text-white' : ''} ${!hasLeaves ? 'text-muted-foreground hover:bg-accent' : ''} ${isToday ? 'ring-2 ring-primary' : ''} ${selectedDate === dateKey ? 'ring-2 ring-blue-600 ring-offset-2 ring-offset-background' : ''} ${isHoveredLeaveDay ? 'shadow-lg ring-2 ring-primary ring-offset-1 ring-offset-background' : ''} `}
                                title={
                                    hasLeaves
                                        ? `${approvedCount} approved, ${pendingCount} pending`
                                        : undefined
                                }
                            >
                                {day}
                                {hasLeaves && leavesOnDay.length > 1 && (
                                    <div className="absolute -top-0.5 -right-0.5 flex h-3 w-3 items-center justify-center rounded-full bg-red-500 text-[7px] text-white">
                                        {leavesOnDay.length}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            </div>
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="relative flex h-full flex-1 flex-col gap-4 rounded-xl p-3">
                <LoadingOverlay isLoading={isPageLoading} />

                <PageHeader
                    title="Leave Calendar"
                    description="View approved employee leaves"
                />

                {/* Filters */}
                <Card>
                    <CardContent className="pt-2">
                        <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
                            <div className="flex flex-wrap items-center gap-3">
                                <Button variant="outline" size="sm" asChild>
                                    <Link href="/form-requests/leave-requests">
                                        <ArrowLeft className="mr-2 h-4 w-4" />
                                        Back to Leave Requests
                                    </Link>
                                </Button>

                                {!isRestrictedRole && campaigns && (
                                    <Select
                                        value={filters.campaign_id || 'all'}
                                        onValueChange={(value) =>
                                            handleFilterChange(
                                                'campaign_id',
                                                value,
                                            )
                                        }
                                    >
                                        <SelectTrigger className="w-[180px]">
                                            <SelectValue placeholder="All Campaigns" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">
                                                All Campaigns
                                            </SelectItem>
                                            {(teamLeadCampaignIds?.length
                                                ? campaigns.filter((c) =>
                                                      teamLeadCampaignIds.includes(
                                                          c.id,
                                                      ),
                                                  )
                                                : campaigns
                                            ).map((campaign) => (
                                                <SelectItem
                                                    key={campaign.id}
                                                    value={String(campaign.id)}
                                                >
                                                    {campaign.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                )}

                                <Select
                                    value={filters.leave_type || 'all'}
                                    onValueChange={(value) =>
                                        handleFilterChange('leave_type', value)
                                    }
                                >
                                    <SelectTrigger className="w-[160px]">
                                        <SelectValue placeholder="All Types" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Leave Types
                                        </SelectItem>
                                        {leaveTypes.map((type) => (
                                            <SelectItem
                                                key={type.value}
                                                value={type.value}
                                            >
                                                {type.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>

                                <Select
                                    value={filters.status || 'all'}
                                    onValueChange={(value) =>
                                        handleFilterChange('status', value)
                                    }
                                >
                                    <SelectTrigger className="w-[140px]">
                                        <SelectValue placeholder="All Status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Status
                                        </SelectItem>
                                        <SelectItem value="approved">
                                            Approved
                                        </SelectItem>
                                        <SelectItem value="pending">
                                            Pending
                                        </SelectItem>
                                    </SelectContent>
                                </Select>

                                <div className="flex items-center rounded-md border">
                                    <Button
                                        variant={
                                            filters.view_mode === 'single'
                                                ? 'secondary'
                                                : 'ghost'
                                        }
                                        size="sm"
                                        className="rounded-r-none"
                                        onClick={() =>
                                            handleFilterChange(
                                                'view_mode',
                                                'single',
                                            )
                                        }
                                    >
                                        <LayoutGrid className="mr-1 h-4 w-4" />
                                        Single
                                    </Button>
                                    <Button
                                        variant={
                                            filters.view_mode === 'multi'
                                                ? 'secondary'
                                                : 'ghost'
                                        }
                                        size="sm"
                                        className="rounded-l-none"
                                        onClick={() =>
                                            handleFilterChange(
                                                'view_mode',
                                                'multi',
                                            )
                                        }
                                    >
                                        <Columns className="mr-1 h-4 w-4" />3
                                        Months
                                    </Button>
                                </div>
                            </div>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={handleToday}
                                >
                                    Today
                                </Button>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    onClick={() => handleMonthChange('prev')}
                                >
                                    <ChevronLeft className="h-4 w-4" />
                                </Button>
                                <div className="min-w-[140px] text-center text-sm font-semibold">
                                    {currentMonth.toLocaleDateString('en-US', {
                                        month: 'long',
                                        year: 'numeric',
                                    })}
                                </div>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    onClick={() => handleMonthChange('next')}
                                >
                                    <ChevronRight className="h-4 w-4" />
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Calendar and Details */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-5">
                    {/* Calendar(s) */}
                    <Card className="lg:col-span-3">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Calendar className="h-5 w-5" />
                                {filters.view_mode === 'multi'
                                    ? '3-Month View'
                                    : 'Monthly View'}
                            </CardTitle>
                            <CardDescription>
                                {
                                    leaves.filter(
                                        (l) => l.status === 'approved',
                                    ).length
                                }{' '}
                                approved,{' '}
                                {
                                    leaves.filter((l) => l.status === 'pending')
                                        .length
                                }{' '}
                                pending in view
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {filters.view_mode === 'multi' ? (
                                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                    {monthsToDisplay.map((monthDate, idx) => (
                                        <div
                                            key={idx}
                                            className="rounded-lg border p-2"
                                        >
                                            {renderMonth(monthDate, true)}
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="mx-auto max-w-lg rounded-lg border p-4">
                                    {renderMonth(currentMonth, false)}
                                </div>
                            )}

                            {/* Legend */}
                            <div className="mt-4 flex flex-wrap gap-4 border-t pt-4 text-xs">
                                <div className="flex items-center gap-2">
                                    <div className="h-4 w-4 rounded bg-green-500 dark:bg-green-600" />
                                    <span>Approved</span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <div className="h-4 w-4 rounded bg-yellow-500 dark:bg-yellow-600" />
                                    <span>Pending</span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <div className="h-4 w-4 rounded bg-gradient-to-br from-green-500 to-yellow-500" />
                                    <span>Both</span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <div className="h-4 w-4 rounded ring-2 ring-primary" />
                                    <span>Today</span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <div className="relative h-4 w-4 rounded bg-green-500">
                                        <div className="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-red-500" />
                                    </div>
                                    <span>Multiple employees</span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Leave List */}
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <CardTitle>
                                        Leave Requests ({displayedLeaves.length}
                                        )
                                    </CardTitle>
                                    <CardDescription>
                                        {selectedDate
                                            ? `On ${format(parseISO(selectedDate), 'MMM d, yyyy')} · grouped by campaign`
                                            : 'Click a date to filter · hover to highlight'}
                                    </CardDescription>
                                </div>
                                {selectedDate && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setSelectedDate(null)}
                                    >
                                        Clear
                                    </Button>
                                )}
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="max-h-[600px] space-y-2 overflow-y-auto pr-2">
                                {displayedLeaves.length === 0 ? (
                                    <div className="py-8 text-center text-muted-foreground">
                                        {selectedDate
                                            ? 'No leaves on this date'
                                            : 'No leaves in this period'}
                                    </div>
                                ) : (
                                    displayGroups.map((group) => (
                                        <React.Fragment
                                            key={group.campaign || 'all'}
                                        >
                                            {group.showHeader && (
                                                <div className="flex items-center gap-2 px-1 pt-2 text-sm font-semibold">
                                                    {group.campaign}
                                                    <span className="text-xs font-normal text-muted-foreground">
                                                        ({group.rows.length})
                                                    </span>
                                                </div>
                                            )}
                                            {group.rows.map(renderLeaveItem)}
                                        </React.Fragment>
                                    ))
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
