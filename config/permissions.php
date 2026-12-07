<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Role Definitions
    |--------------------------------------------------------------------------
    |
    | Define all the roles available in the system.
    | These should match the enum values in the users table migration.
    |
    */
    'roles' => [
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
        'team_lead' => 'Team Lead',
        'agent' => 'Agent',
        'hr' => 'HR',
        'it' => 'IT',
        'utility' => 'Utility',
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission Definitions
    |--------------------------------------------------------------------------
    |
    | Define all available permissions in the system.
    | Permissions are grouped by feature/module for better organization.
    |
    */
    'permissions' => [
        'knowledge_base.view' => 'Read Knowledge Base',
        'knowledge_base.create' => 'Create Knowledge Base Articles',
        'knowledge_base.edit' => 'Edit Own Knowledge Base Articles',
        'knowledge_base.edit_all' => 'Edit All Knowledge Base Articles',
        'knowledge_base.approve' => 'Review and Publish Knowledge Base Articles',
        'knowledge_base.manage_taxonomy' => 'Manage Knowledge Base Categories and Tags',
        'knowledge_base.archive' => 'Archive Knowledge Base Articles',
        // Dashboard
        'dashboard.view' => 'View Dashboard',

        // User Management
        'accounts.view' => 'View User Accounts',
        'accounts.create' => 'Create User Accounts',
        'accounts.edit' => 'Edit User Accounts',
        'accounts.delete' => 'Delete User Accounts',

        // Hardware Specs (RAM, Disk, Processor, Monitor)
        'hardware.view' => 'View Hardware Specs',
        'hardware.create' => 'Create Hardware Specs',
        'hardware.edit' => 'Edit Hardware Specs',
        'hardware.delete' => 'Delete Hardware Specs',

        // PC Specs
        'pcspecs.view' => 'View PC Specs',
        'pcspecs.create' => 'Create PC Specs',
        'pcspecs.edit' => 'Edit PC Specs',
        'pcspecs.delete' => 'Delete PC Specs',
        'pcspecs.qrcode' => 'Generate PC QR Codes',
        'pcspecs.update_issue' => 'Update PC Issues',

        // Sites & Campaigns
        'sites.view' => 'View Sites',
        'sites.create' => 'Create Sites',
        'sites.edit' => 'Edit Sites',
        'sites.delete' => 'Delete Sites',
        'campaigns.view' => 'View Campaigns',
        'campaigns.create' => 'Create Campaigns',
        'campaigns.edit' => 'Edit Campaigns',
        'campaigns.delete' => 'Delete Campaigns',

        // Stations
        'stations.view' => 'View Stations',
        'stations.create' => 'Create Stations',
        'stations.edit' => 'Edit Stations',
        'stations.delete' => 'Delete Stations',
        'stations.qrcode' => 'Generate Station QR Codes',
        'stations.bulk' => 'Bulk Create Stations',

        // PC Transfers
        'pc_transfers.view' => 'View PC Transfers',
        'pc_transfers.create' => 'Transfer PCs',
        'pc_transfers.remove' => 'Remove PC from Station',
        'pc_transfers.history' => 'View Transfer History',

        // PC Maintenance
        'pc_maintenance.view' => 'View PC Maintenance',
        'pc_maintenance.create' => 'Create Maintenance Records',
        'pc_maintenance.edit' => 'Edit Maintenance Records',
        'pc_maintenance.delete' => 'Delete Maintenance Records',

        // Attendance Management
        'attendance.view' => 'View Attendance Records',
        'attendance.create' => 'Create Attendance Records',
        'attendance.import' => 'Import Attendance Data',
        'attendance.review' => 'Review Attendance',
        'attendance.verify' => 'Verify Attendance',
        'attendance.approve' => 'Approve Attendance',
        'attendance.statistics' => 'View Attendance Statistics',
        'attendance.delete' => 'Delete Attendance Records',
        'attendance.request_undertime_approval' => 'Request Undertime Approval',
        'attendance.approve_undertime' => 'Approve/Reject Undertime Requests',

        // Employee Schedules
        'schedules.view' => 'View Employee Schedules',
        'schedules.create' => 'Create Employee Schedules',
        'schedules.edit' => 'Edit Employee Schedules',
        'schedules.delete' => 'Delete Employee Schedules',
        'schedules.toggle' => 'Toggle Schedule Active Status',

        // Biometric Records
        'biometric.view' => 'View Biometric Records',
        'biometric.reprocess' => 'Reprocess Biometric Data',
        'biometric.anomalies' => 'View Biometric Anomalies',
        'biometric.export' => 'Export Biometric Data',
        'biometric.retention' => 'Manage Retention Policies',

        // Attendance Points
        'attendance_points.view' => 'View Attendance Points',
        'attendance_points.create' => 'Create Manual Attendance Points',
        'attendance_points.edit' => 'Edit Manual Attendance Points',
        'attendance_points.delete' => 'Delete Manual Attendance Points',
        'attendance_points.excuse' => 'Excuse Attendance Points',
        'attendance_points.export' => 'Export Attendance Points',
        'attendance_points.rescan' => 'Rescan Attendance Points',
        'attendance_points.manage' => 'Manage Attendance Points (cleanup, regenerate, expire-all, gbro fixes)',

        // Leave Requests
        'leave.view' => 'View Leave Requests',
        'leave.create' => 'Create Leave Requests',
        'leave.edit' => 'Edit Leave Requests',
        'leave.approve' => 'Approve Leave Requests',
        'leave.deny' => 'Deny Leave Requests',
        'leave.cancel' => 'Cancel Leave Requests',
        'leave.delete' => 'Delete Leave Requests',
        'leave.view_all' => 'View All Leave Requests',
        'leave.revert_denial' => 'Revert Denied Leave Requests',

        // Leave Credits
        'leave_credits.view_all' => 'View All Leave Credits',
        'leave_credits.view_own' => 'View Own Leave Credits',
        'leave_credits.edit' => 'Edit Leave Credits',

        // IT Concerns
        'it_concerns.view' => 'View IT Concerns',
        'it_concerns.create' => 'Create IT Concerns',
        'it_concerns.edit' => 'Edit IT Concerns',
        'it_concerns.delete' => 'Delete IT Concerns',
        'it_concerns.assign' => 'Assign IT Concerns',
        'it_concerns.resolve' => 'Resolve IT Concerns',

        // Medication Requests
        'medication_requests.view' => 'View Medication Requests',
        'medication_requests.create' => 'Create Medication Requests',
        'medication_requests.update' => 'Update Medication Requests Status',
        'medication_requests.delete' => 'Delete Medication Requests',

        // Form Requests Retention
        'form_requests.retention' => 'Manage Form Requests Retention Policies',

        // Notifications
        'notifications.send' => 'Send Notifications to Users',
        'notifications.send_all' => 'Send Notifications to All Users',

        // Settings
        'settings.view' => 'Access Settings',
        'settings.account' => 'Manage Account Settings',
        'settings.password' => 'Change Password',

        // Activity Logs
        'activity_logs.view' => 'View Activity Logs',

        // Coaching Logs
        'coaching.view_own' => 'View Own Coaching Logs',
        'coaching.view_team' => 'View Team Coaching Logs',
        'coaching.view_all' => 'View All Coaching Logs',
        'coaching.create' => 'Create Coaching Sessions',
        'coaching.edit' => 'Edit Coaching Sessions',
        'coaching.delete' => 'Delete Coaching Sessions',
        'coaching.acknowledge' => 'Acknowledge Coaching Sessions',
        'coaching.review' => 'Review/Verify Coaching Sessions',
        'coaching.export' => 'Export Coaching Logs',
        'coaching.settings' => 'Manage Coaching Settings',
        'coaching.manage_exclusions' => 'Manage Coaching Exclusions',

        // Break Timer
        'break_timer.view' => 'View Break Timer',
        'break_timer.use' => 'Use Break Timer',
        'break_timer.dashboard' => 'View Break Timer Dashboard',
        'break_timer.reports' => 'View Break Timer Reports',
        'break_timer.manage_policy' => 'Manage Break Policies',
        'break_timer.retention' => 'Manage Break Timer Retention Policies',
        'break_timer.reset' => 'Reset Break Timer Shift',
        'break_timer.force_end' => 'Force End Agent Break Session',
        'break_timer.restore' => 'Restore Ended Break Session',
        'break_timer.void_session' => 'Void/Cancel a Break Session (frees quota)',
        'break_timer.reimburse' => 'Reimburse Minutes to a Break Session',

        // Database Backups
        'database_backups.view' => 'View Database Backups',
        'database_backups.create' => 'Create Database Backups',
        'database_backups.download' => 'Download Database Backups',
        'database_backups.delete' => 'Delete Database Backups',
        'database_backups.clean' => 'Clean Old Database Backups',
    ],

    /*
    |--------------------------------------------------------------------------
    | Role Permissions Matrix
    |--------------------------------------------------------------------------
    |
    | Define which permissions each role has.
    | Use '*' to grant all permissions to a role.
    |
    */
    'role_permissions' => [
        'super_admin' => ['*'], // Super Admin has all permissions

        'admin' => [
            'knowledge_base.view', 'knowledge_base.create', 'knowledge_base.edit', 'knowledge_base.edit_all', 'knowledge_base.approve', 'knowledge_base.manage_taxonomy', 'knowledge_base.archive',
            'dashboard.view',
            'accounts.view', 'accounts.create', 'accounts.edit', 'accounts.delete',
            'sites.view', 'sites.create', 'sites.edit', 'sites.delete',
            'campaigns.view', 'campaigns.create', 'campaigns.edit', 'campaigns.delete',
            'stations.view',
            'attendance.view', 'attendance.create', 'attendance.import', 'attendance.review', 'attendance.verify', 'attendance.approve', 'attendance.statistics', 'attendance.delete', 'attendance.request_undertime_approval', 'attendance.approve_undertime',
            'schedules.view', 'schedules.create', 'schedules.edit', 'schedules.delete', 'schedules.toggle',
            'biometric.view', 'biometric.reprocess', 'biometric.anomalies', 'biometric.export', 'biometric.retention',
            'attendance_points.view', 'attendance_points.create', 'attendance_points.edit', 'attendance_points.delete', 'attendance_points.excuse', 'attendance_points.export', 'attendance_points.rescan', 'attendance_points.manage',
            'leave.view', 'leave.create', 'leave.edit', 'leave.approve', 'leave.deny', 'leave.cancel', 'leave.delete', 'leave.view_all',
            'leave_credits.view_all', 'leave_credits.view_own', 'leave_credits.edit',
            'it_concerns.view', 'it_concerns.create', 'it_concerns.assign',
            'medication_requests.view', 'medication_requests.create', 'medication_requests.update', 'medication_requests.delete',
            'form_requests.retention',
            'notifications.send', 'notifications.send_all',
            'coaching.view_all', 'coaching.create', 'coaching.edit', 'coaching.delete', 'coaching.review', 'coaching.export', 'coaching.settings', 'coaching.manage_exclusions',
            'break_timer.view', 'break_timer.use', 'break_timer.dashboard', 'break_timer.reports', 'break_timer.manage_policy', 'break_timer.retention', 'break_timer.reset', 'break_timer.force_end', 'break_timer.restore', 'break_timer.void_session', 'break_timer.reimburse',
            'settings.view', 'settings.account', 'settings.password',
        ],

        'team_lead' => [
            'knowledge_base.view', 'knowledge_base.create', 'knowledge_base.edit',
            'dashboard.view',
            'attendance.view', 'attendance.create', 'attendance.import', 'attendance.review', 'attendance.verify', 'attendance.approve', 'attendance.statistics', 'attendance.delete', 'attendance.request_undertime_approval',
            'schedules.view', 'schedules.create', 'schedules.edit', 'schedules.delete', 'schedules.toggle',
            'biometric.view', 'biometric.reprocess',
            'attendance_points.view', 'attendance_points.create', 'attendance_points.export',
            'leave.view', 'leave.create', 'leave.cancel',
            'leave_credits.view_all', 'leave_credits.view_own',
            'it_concerns.view', 'it_concerns.create',
            'medication_requests.view', 'medication_requests.create', 'medication_requests.update',
            'coaching.view_own', 'coaching.view_team', 'coaching.create', 'coaching.edit', 'coaching.delete', 'coaching.acknowledge',
            'break_timer.view', 'break_timer.use', 'break_timer.dashboard', 'break_timer.reports', 'break_timer.reset', 'break_timer.force_end', 'break_timer.restore', 'break_timer.void_session', 'break_timer.reimburse',
            'notifications.send', 'notifications.send_all',
            'settings.account', 'settings.password',
        ],

        'agent' => [
            'knowledge_base.view',
            'dashboard.view',
            'attendance.view',
            'attendance_points.view',
            'leave.view', 'leave.create', 'leave.cancel',
            'leave_credits.view_own',
            'it_concerns.create',
            'medication_requests.view', 'medication_requests.create',
            'coaching.view_own', 'coaching.acknowledge',
            'break_timer.view', 'break_timer.use', 'break_timer.reset',
            'settings.account',
        ],

        'hr' => [
            'knowledge_base.view', 'knowledge_base.create', 'knowledge_base.edit',
            'dashboard.view',
            'accounts.view', 'accounts.create', 'accounts.edit', 'accounts.delete',
            'attendance.view', 'attendance.create', 'attendance.import', 'attendance.review', 'attendance.verify', 'attendance.approve', 'attendance.statistics', 'attendance.delete', 'attendance.request_undertime_approval', 'attendance.approve_undertime',
            'schedules.view', 'schedules.create', 'schedules.edit', 'schedules.delete', 'schedules.toggle',
            'biometric.view', 'biometric.reprocess', 'biometric.anomalies', 'biometric.export', 'biometric.retention',
            'attendance_points.view', 'attendance_points.create', 'attendance_points.edit', 'attendance_points.delete', 'attendance_points.excuse', 'attendance_points.export', 'attendance_points.rescan', 'attendance_points.manage',
            'leave.view', 'leave.create', 'leave.edit', 'leave.approve', 'leave.deny', 'leave.cancel', 'leave.delete', 'leave.view_all',
            'leave_credits.view_all', 'leave_credits.view_own', 'leave_credits.edit',
            'medication_requests.view', 'medication_requests.create', 'medication_requests.update', 'medication_requests.delete',
            'coaching.review', 'coaching.export', 'coaching.manage_exclusions',
            'break_timer.view', 'break_timer.dashboard', 'break_timer.reports', 'break_timer.force_end', 'break_timer.restore',
            'notifications.send', 'notifications.send_all',
            'settings.account', 'settings.password',
        ],

        'it' => [
            'knowledge_base.view', 'knowledge_base.create', 'knowledge_base.edit', 'knowledge_base.edit_all', 'knowledge_base.approve', 'knowledge_base.manage_taxonomy', 'knowledge_base.archive',
            'dashboard.view',
            'accounts.view', 'accounts.create', 'accounts.edit', 'accounts.delete',
            'hardware.view', 'hardware.create', 'hardware.edit', 'hardware.delete',
            'pcspecs.view', 'pcspecs.create', 'pcspecs.edit', 'pcspecs.delete', 'pcspecs.qrcode', 'pcspecs.update_issue',
            'sites.view', 'sites.create', 'sites.edit', 'sites.delete',
            'campaigns.view', 'campaigns.create', 'campaigns.edit', 'campaigns.delete',
            'stations.view', 'stations.create', 'stations.edit', 'stations.delete', 'stations.qrcode', 'stations.bulk',
            'pc_transfers.view', 'pc_transfers.create', 'pc_transfers.remove', 'pc_transfers.history',
            'pc_maintenance.view', 'pc_maintenance.create', 'pc_maintenance.edit', 'pc_maintenance.delete',
            'attendance.view',
            'attendance_points.view',
            'leave.view', 'leave.create', 'leave.cancel',
            'leave_credits.view_own',
            'it_concerns.view', 'it_concerns.create', 'it_concerns.edit', 'it_concerns.delete', 'it_concerns.assign', 'it_concerns.resolve',
            'medication_requests.view', 'medication_requests.create',
            'form_requests.retention',
            'break_timer.view', 'break_timer.use', 'break_timer.dashboard', 'break_timer.force_end', 'break_timer.restore',
            'notifications.send', 'notifications.send_all',
            'settings.account', 'settings.password',
        ],

        'utility' => [
            'knowledge_base.view',
            'dashboard.view',
            'attendance.view',
            'attendance_points.view',
            'leave.view', 'leave.create', 'leave.cancel',
            'leave_credits.view_own',
            'settings.account',
        ],
    ],
];
