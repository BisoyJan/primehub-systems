# Role Access Matrix - Configuration Sheet

This document defines which roles can access which pages and features.

**Instructions:** For each section below, mark which roles should have access to each feature.

**Available Roles:**
- `Super Admin` - Full system access
- `Admin` - Administrative access
- `Team Lead` - Supervisor access  
- `Agent` - Basic user access
- `HR` - HR-focused access
- `IT` - IT-focused access
- `Utility` - Minimal access

---

## Knowledge Base

All access retains the existing login, account approval, verification, and
schedule setup requirements.

| Action | Super Admin | Admin | IT | HR | Team Lead | Agent | Utility |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Read published articles / bookmark | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| Create / edit own articles | Yes | Yes | Yes | Yes | Yes | No | No |
| Edit others' articles | Yes | Yes | Yes | No | No | No | No |
| Review / publish (including own) | Yes | Yes | Yes | No | No | No | No |
| Manage categories/tags / archive | Yes | Yes | Yes | No | No | No | No |

Submitted revisions are locked until approved, rejected, or withdrawn. Readers
see only the current published version and its files. Editing rights grant
history access and restoration as a new draft; every reviewing role can edit all
articles, so reviewers see all drafts and history. Archive hides content from
readers while preserving history. Notifications are in-app only, never email.

An article limited to selected readers is readable only by the ticked users,
members of the ticked roles, its author, and every reviewing role (Super Admin,
Admin, IT). The "Read published articles" row above applies to unrestricted
articles. Reader changes take effect when the draft is saved, without review.

---

## 1. DASHBOARD MODULE

### Dashboard Page (`/dashboard`)
**Features:**
- [X] View dashboard
- [X] View statistics
- [X] View quick access panels

**Roles with Access:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

---

## 2. COMPUTER SPECS MODULE

### 2.1 RAM Specs (`/ramspecs`)

**View List:**
- [X] Super Admin
- [] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create New:**
- [X] Super Admin
- [] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 2.2 Disk Specs (`/diskspecs`)

**View List:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create New:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 2.3 Processor Specs (`/processorspecs`)

**View List:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create New:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 2.4 Monitor Specs (`/monitorspecs`)

**View List:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create New:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 2.5 PC Specs (`/pcspecs`)

**View List:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**View Details:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create New:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Update Issue Status:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Generate QR Codes:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 2.6 Stocks (`/stocks`)

**View Inventory:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create Stock Entry:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit Stock:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete Stock:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Adjust Stock Levels:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

## 3. STATION MANAGEMENT MODULE

### 3.1 Sites (`/sites`)

**View List:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create New:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 3.2 Campaigns (`/campaigns`)

**View List:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create New:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 3.3 Stations (`/stations`)

**View List:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create Single Station:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Bulk Create Stations:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit Station:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete Station:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Generate QR Codes:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Scan QR Code:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 3.4 PC Transfer (`/pc-transfers`)

**View Current Assignments:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Transfer PC (Single):**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Bulk Transfer:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Remove PC from Station:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**View Transfer History:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

### 3.5 PC Maintenance (`/pc-maintenance`)

**View Maintenance Records:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Create Maintenance Record:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Edit Maintenance Record:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

**Delete Maintenance Record:**
- [X] Super Admin
- [ ] Admin
- [ ] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

---

## 4. ATTENDANCE MODULE

### 4.1 Attendance Dashboard (`/attendance/dashboard`)

**View Dashboard:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

**View Statistics:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

---

### 4.2 Attendance Management (`/attendance`)

**View Attendance Records:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [ ] IT
- [ ] Utility


**Import Attendance Data:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Review Attendance:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Verify Attendance:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Approve Attendance:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Delete Attendance:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

### 4.3 Employee Schedules (`/employee-schedules`)

**View Schedules:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Create Schedule:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Edit Schedule:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Delete Schedule:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Toggle Schedule Active:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

### 4.4 Biometric Records (`/biometric-records`)

**View Records:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**View Record Details:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

### 4.5 Biometric Reprocessing (`/biometric-reprocessing`)

**View Reprocessing Page:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Preview Reprocessing:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Reprocess Data:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Fix Statuses:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

### 4.6 Biometric Anomalies (`/biometric-anomalies`)

**View Anomalies:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Detect New Anomalies:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

### 4.7 Biometric Export (`/biometric-export`)

**Access Export Page:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Export Data:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

### 4.8 Biometric Retention Policies (`/biometric-retention-policies`)

**View Policies:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Create Policy:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Edit Policy:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Delete Policy:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Toggle Policy:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

### 4.9 Attendance Uploads (`/attendance-uploads`)

**View Recent Uploads:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**View Upload Details:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

### 4.10 Attendance Points (`/attendance-points`)

**View All Points:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**View User Points:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Excuse Points:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Unexcuse Points:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Export Points:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Rescan Points:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

---

## 5. LEAVE MANAGEMENT MODULE

### Leave Requests (`/leave-requests`)

**View Own Leave Requests:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

**View All Leave Requests:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Create Leave Request:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

**Approve Leave Request:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Deny Leave Request:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Cancel Own Leave Request:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

---

## 6. ACCOUNT MANAGEMENT MODULE

### User Accounts (`/accounts`)

**View User List:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [ ] IT
- [ ] Utility

**Create User Account:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [X] IT
- [ ] Utility

**Edit User Account:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [X] IT
- [ ] Utility

**Delete User Account:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [X] HR
- [X] IT
- [ ] Utility

**Assign User Role:**
- [X] Super Admin
- [X] Admin
- [ ] Team Lead
- [ ] Agent
- [X] HR
- [X] IT
- [ ] Utility

---

## 7. SETTINGS MODULE

### Account Settings (`/settings/account`)
**Access:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

### Password Settings (`/settings/password`)
**Access:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [ ] Agent
- [ ] HR
- [X] IT
- [ ] Utility

### Preferences (`/settings/preferences`)
**Access:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

### Appearance (`/settings/appearance`)
**Access:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

### Two-Factor Authentication (`/settings/two-factor`)
**Access:**
- [X] Super Admin
- [X] Admin
- [X] Team Lead
- [X] Agent
- [X] HR
- [X] IT
- [X] Utility

---

## NEXT STEPS

Once you've checked the boxes above:

1. **Save this file** with your decisions
2. **Share it back** - I'll implement the exact permissions you specified
3. I'll update:
   - ✅ Backend routes with middleware
   - ✅ Frontend pages with authorization components
   - ✅ Sidebar navigation filtering
   - ✅ Config/permissions.php (if needed)

**Tips:**
- `Super Admin` should probably have access to everything
- `Admin` typically has most features except system-level settings
- `HR` focuses on attendance, schedules, and leave
- `IT` focuses on hardware, PCs, and infrastructure
- `Agent` typically has read-only access
- `Team Lead` is a middle-ground between Agent and Admin
