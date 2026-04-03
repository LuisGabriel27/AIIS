document.addEventListener('DOMContentLoaded', () => {
    const paginators = setupPaginatedTables();
    setupTableExport();
    setupStudentFilters(paginators);
    setupFinancialFilters(paginators);
    setupStudentModal();
    setupTeacherModal();
    setupGenericModals();
    setupCalendarEditor();
    setupAdminAccountEditor();
    setupAttendanceEditor();
    setupCalendar();
    setupStudentIdInputs();
    initDashboardCharts();
    initFinancialCharts();
});

function setupStudentIdInputs() {
    document.querySelectorAll('[data-student-id-input]').forEach(input => {
        if (!input.value.trim()) {
            const year = new Date().getFullYear();
            input.value = `STU-${year}-${Math.floor(1000 + Math.random() * 9000)}`;
        }
    });
}

function setupPaginatedTables() {
    const paginators = {};

    document.querySelectorAll('[data-paginated-table]').forEach(table => {
        const pageSize = parseInt(table.getAttribute('data-paginated-table') || '15', 10);
        const rows = Array.from(table.querySelectorAll('tbody tr'));
        const paginationContainer = document.querySelector(`[data-pagination="${table.id}"]`);
        const paginator = {
            rows,
            filteredRows: rows,
            currentPage: 1,
            pageSize,
            render() {
                rows.forEach(row => {
                    row.style.display = 'none';
                });

                const totalPages = Math.max(1, Math.ceil(this.filteredRows.length / this.pageSize));
                if (this.currentPage > totalPages) {
                    this.currentPage = totalPages;
                }

                const start = (this.currentPage - 1) * this.pageSize;
                const end = start + this.pageSize;
                this.filteredRows.slice(start, end).forEach(row => {
                    row.style.display = '';
                });

                if (!paginationContainer) {
                    return;
                }

                paginationContainer.innerHTML = '';
                for (let page = 1; page <= totalPages; page++) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = String(page);
                    if (page === this.currentPage) {
                        button.classList.add('is-active');
                    }
                    button.addEventListener('click', () => {
                        this.currentPage = page;
                        this.render();
                    });
                    paginationContainer.appendChild(button);
                }
            },
            setFilteredRows(nextRows) {
                this.filteredRows = nextRows;
                this.currentPage = 1;
                this.render();
            }
        };

        paginator.render();
        paginators[table.id] = paginator;
    });

    return paginators;
}

function setupTableExport() {
    document.querySelectorAll('[data-export-table]').forEach(button => {
        button.addEventListener('click', () => {
            const tableId = button.getAttribute('data-export-table');
            const table = document.getElementById(tableId);
            if (!table) {
                return;
            }

            const headers = Array.from(table.querySelectorAll('thead th')).map(cell => cell.textContent.trim());
            const visibleRows = Array.from(table.querySelectorAll('tbody tr')).filter(row => row.style.display !== 'none');
            const rows = visibleRows.map(row => Array.from(row.querySelectorAll('td')).map(cell => cell.textContent.replace(/\s+/g, ' ').trim()));
            const csv = [headers, ...rows]
                .map(line => line.map(value => `"${value.replace(/"/g, '""')}"`).join(','))
                .join('\n');

            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `${tableId}-${new Date().toISOString().slice(0, 10)}.csv`;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(link.href);
        });
    });
}

function setupStudentFilters(paginators) {
    const table = document.getElementById('students-table');
    if (!table) {
        return;
    }

    const paginator = paginators['students-table'];
    const searchInput = document.querySelector('[data-student-search]');
    const gradeSelect = document.querySelector('[data-student-grade]');
    const sectionSelect = document.querySelector('[data-student-section]');
    const yearSelect = document.querySelector('[data-student-year]');
    const rows = Array.from(table.querySelectorAll('tbody tr'));

    const applyFilters = () => {
        const search = (searchInput ? searchInput.value : '').trim().toLowerCase();
        const grade = gradeSelect ? gradeSelect.value : '';
        const section = sectionSelect ? sectionSelect.value : '';
        const year = yearSelect ? yearSelect.value : '';

        const filteredRows = rows.filter(row => {
            const matchesSearch = search === '' || row.dataset.name.includes(search) || row.dataset.code.includes(search);
            const matchesGrade = grade === '' || row.dataset.grade === grade;
            const matchesSection = section === '' || row.dataset.section === section;
            const matchesYear = year === '' || row.dataset.year === year;
            return matchesSearch && matchesGrade && matchesSection && matchesYear;
        });

        paginator.setFilteredRows(filteredRows);
    };

    [searchInput, gradeSelect, sectionSelect, yearSelect].forEach(control => {
        if (!control) {
            return;
        }
        control.addEventListener('input', applyFilters);
        control.addEventListener('change', applyFilters);
    });
}

function setupFinancialFilters(paginators) {
    const table = document.getElementById('financials-table');
    if (!table) {
        return;
    }

    const paginator = paginators['financials-table'];
    const statusSelect = document.querySelector('[data-payment-status-filter]');
    const gradeSelect = document.querySelector('[data-payment-grade-filter]');
    const monthSelect = document.querySelector('[data-payment-month-filter]');
    const rows = Array.from(table.querySelectorAll('tbody tr'));

    const applyFilters = () => {
        const status = statusSelect ? statusSelect.value : '';
        const grade = gradeSelect ? gradeSelect.value : '';
        const month = monthSelect ? monthSelect.value : '';
        const filteredRows = rows.filter(row => {
            const matchesStatus = status === '' || row.dataset.status === status;
            const matchesGrade = grade === '' || row.dataset.grade === grade;
            const matchesMonth = month === '' || row.dataset.month === month;
            return matchesStatus && matchesGrade && matchesMonth;
        });
        paginator.setFilteredRows(filteredRows);
    };

    [statusSelect, gradeSelect, monthSelect].forEach(control => {
        if (!control) {
            return;
        }
        control.addEventListener('change', applyFilters);
    });
}

function setupStudentModal() {
    const modal = document.getElementById('student-view-modal');
    const profiles = window.adminPageData && window.adminPageData.students ? window.adminPageData.students.profiles : null;
    if (!modal || !profiles) {
        return;
    }

    document.querySelectorAll('[data-open-student-modal]').forEach(button => {
        button.addEventListener('click', () => {
            const profile = profiles[button.getAttribute('data-open-student-modal')];
            if (!profile) {
                return;
            }

            setText('#student-modal-name', profile.name);
            setText('#student-modal-code', profile.studentCode);
            setText('#student-modal-grade', profile.grade);
            setText('#student-modal-section', profile.section);
            setText('#student-modal-dob', profile.dateOfBirth);
            setText('#student-modal-gender', profile.gender || '--');
            setText('#student-modal-guardian-name', profile.guardianName || '--');
            setText('#student-modal-guardian-email', profile.guardianEmail || '--');
            setText('#student-modal-guardian-phone', profile.guardianPhone || '--');
            setText('#student-modal-guardian-relationship', profile.guardianRelationship || '--');
            setText('#student-modal-total-fee', profile.totalFee);
            setText('#student-modal-amount-paid', profile.amountPaid);
            setText('#student-modal-remaining-balance', profile.remainingBalance);
            setText('#student-modal-payment-plan', profile.paymentPlan);
            setText('#student-modal-avatar', initialsFromName(profile.name));
            const attendanceContainer = modal.querySelector('#student-modal-attendance');
            attendanceContainer.innerHTML = '';
            (profile.attendance || []).forEach(item => {
                const badge = document.createElement('span');
                badge.className = `admin-attendance-pill ${item.status === 'present' ? 'is-present' : 'is-absent'}`;
                badge.textContent = `${item.date} ${item.status === 'present' ? 'P' : 'A'}`;
                attendanceContainer.appendChild(badge);
            });
            const editLink = modal.querySelector('#student-modal-edit-link');
            if (editLink) {
                editLink.href = profile.editUrl;
            }
            openModal(modal);
        });
    });
}

function setupTeacherModal() {
    const modal = document.getElementById('teacher-view-modal');
    const profiles = window.adminPageData && window.adminPageData.teachers ? window.adminPageData.teachers.profiles : null;
    if (!modal || !profiles) {
        return;
    }

    document.querySelectorAll('[data-open-teacher-modal]').forEach(button => {
        button.addEventListener('click', () => {
            const profile = profiles[button.getAttribute('data-open-teacher-modal')];
            if (!profile) {
                return;
            }

            setText('#teacher-modal-name', profile.name);
            const details = modal.querySelector('#teacher-modal-details');
            details.innerHTML = `
                <div><dt>Email</dt><dd>${profile.email || '--'}</dd></div>
                <div><dt>Phone</dt><dd>${profile.phone || '--'}</dd></div>
                <div><dt>Subject</dt><dd>${profile.subject || '--'}</dd></div>
                <div><dt>Grade Assigned</dt><dd>${profile.grade || '--'}</dd></div>
                <div><dt>Section</dt><dd>${profile.section || '--'}</dd></div>
                <div><dt>Status</dt><dd>${profile.status || '--'}</dd></div>
            `;
            openModal(modal);
        });
    });
}

function setupGenericModals() {
    document.querySelectorAll('[data-close-modal]').forEach(button => {
        button.addEventListener('click', () => {
            const modal = button.closest('.admin-modal');
            closeModal(modal);
        });
    });

    document.querySelectorAll('.admin-modal').forEach(modal => {
        modal.addEventListener('click', event => {
            if (event.target === modal) {
                closeModal(modal);
            }
        });
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            document.querySelectorAll('.admin-modal.is-open').forEach(closeModal);
        }
    });
}

function setupCalendarEditor() {
    const calendarData = window.adminPageData && window.adminPageData.calendar ? window.adminPageData.calendar : null;
    const modal = document.getElementById('calendar-event-modal');
    if (!calendarData || !modal) {
        return;
    }

    const eventMap = {};
    (calendarData.events || []).forEach(event => {
        eventMap[String(event.id)] = event;
    });

    const title = modal.querySelector('#calendar-modal-title');
    const form = modal.querySelector('#calendar-event-form');
    const actionInput = modal.querySelector('#calendar-event-action');
    const idInput = modal.querySelector('#calendar-event-id');
    const titleInput = modal.querySelector('#calendar-event-title');
    const dateInput = modal.querySelector('#calendar-event-date');
    const endDateInput = modal.querySelector('#calendar-event-end-date');
    const categoryInput = modal.querySelector('#calendar-event-category');
    const descriptionInput = modal.querySelector('#calendar-event-description');
    const participantsInput = modal.querySelector('#calendar-event-participants');
    const locationInput = modal.querySelector('#calendar-event-location');
    const submitButton = modal.querySelector('#calendar-submit-button');

    const openCreate = () => {
        actionInput.value = 'create_event';
        idInput.value = '';
        form.reset();
        title.textContent = 'Add Event';
        submitButton.textContent = 'Save Event';
        openModal(modal);
    };

    const openEditById = eventId => {
        const event = eventMap[String(eventId)];
        if (!event) {
            return;
        }

        actionInput.value = 'update_event';
        idInput.value = String(event.id);
        titleInput.value = event.title || '';
        dateInput.value = event.event_date || '';
        endDateInput.value = event.end_date || '';
        categoryInput.value = event.category || 'academic';
        descriptionInput.value = event.description || '';
        participantsInput.value = event.participants || '';
        locationInput.value = event.location || '';
        title.textContent = 'Edit Event';
        submitButton.textContent = 'Update Event';
        openModal(modal);
    };

    window.adminCalendarEditor = { openCreate, openEditById };

    document.querySelectorAll('[data-open-calendar-modal]').forEach(button => {
        button.addEventListener('click', openCreate);
    });

    document.querySelectorAll('[data-open-calendar-edit]').forEach(button => {
        button.addEventListener('click', () => openEditById(button.getAttribute('data-open-calendar-edit')));
    });
}

function setupAdminAccountEditor() {
    const settingsData = window.adminPageData && window.adminPageData.settings ? window.adminPageData.settings : null;
    const modal = document.getElementById('admin-account-modal');
    if (!settingsData || !modal) {
        return;
    }

    const accounts = settingsData.adminAccounts || {};
    const title = modal.querySelector('#admin-account-modal-title');
    const actionInput = modal.querySelector('#admin-account-action');
    const idInput = modal.querySelector('#admin-account-id');
    const firstNameInput = modal.querySelector('#admin-account-first-name');
    const lastNameInput = modal.querySelector('#admin-account-last-name');
    const emailInput = modal.querySelector('#admin-account-email');
    const passwordInput = modal.querySelector('#admin-account-password');
    const passwordLabel = modal.querySelector('#admin-account-password-label');
    const roleInput = modal.querySelector('#admin-account-role');
    const statusInput = modal.querySelector('#admin-account-status');
    const submitButton = modal.querySelector('#admin-account-submit');

    const openAdd = () => {
        actionInput.value = 'add_admin';
        idInput.value = '';
        firstNameInput.value = '';
        lastNameInput.value = '';
        emailInput.value = '';
        passwordInput.value = '';
        passwordInput.required = true;
        passwordLabel.textContent = 'Password';
        roleInput.value = 'admin';
        statusInput.value = 'active';
        title.textContent = 'Add Admin Account';
        submitButton.textContent = 'Add Admin';
        openModal(modal);
    };

    const openEdit = adminId => {
        const account = accounts[String(adminId)];
        if (!account) {
            return;
        }

        actionInput.value = 'update_admin';
        idInput.value = String(account.id);
        firstNameInput.value = account.firstName || '';
        lastNameInput.value = account.lastName || '';
        emailInput.value = account.email || '';
        passwordInput.value = '';
        passwordInput.required = false;
        passwordLabel.textContent = 'Password (leave blank to keep current)';
        roleInput.value = account.role || 'admin';
        statusInput.value = account.status || 'active';
        title.textContent = 'Edit Admin Account';
        submitButton.textContent = 'Save Changes';
        openModal(modal);
    };

    document.querySelectorAll('[data-open-admin-modal]').forEach(button => {
        button.addEventListener('click', openAdd);
    });

    document.querySelectorAll('[data-open-admin-edit]').forEach(button => {
        button.addEventListener('click', () => openEdit(button.getAttribute('data-open-admin-edit')));
    });
}

function setupAttendanceEditor() {
    const attendanceData = window.adminPageData && window.adminPageData.attendance ? window.adminPageData.attendance : null;
    if (!attendanceData) {
        return;
    }

    document.querySelectorAll('[data-attendance-edit]').forEach(button => {
        button.addEventListener('click', async () => {
            const row = button.closest('[data-attendance-row]');
            if (!row) {
                return;
            }

            const currentStatus = row.dataset.status;
            const nextStatus = currentStatus === 'present' ? 'absent' : 'present';

            const response = await fetch(attendanceData.updateUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    student_id: row.dataset.studentId,
                    date: button.dataset.date,
                    status: nextStatus,
                })
            });
            const result = await response.json();
            if (!result.success) {
                return;
            }

            row.dataset.status = result.status;
            const badge = row.querySelector('[data-attendance-status]');
            badge.textContent = result.status_label;
            badge.className = `admin-status-badge ${result.status_class}`;
            const markedByCell = row.querySelector('[data-marked-by]');
            markedByCell.textContent = result.marked_by;
            updateAttendanceSummaryCounts();
        });
    });
}

function updateAttendanceSummaryCounts() {
    let present = 0;
    let absent = 0;
    let notRecorded = 0;
    document.querySelectorAll('[data-attendance-row]').forEach(row => {
        if (row.dataset.status === 'present') {
            present += 1;
        } else if (row.dataset.status === 'absent') {
            absent += 1;
        } else {
            notRecorded += 1;
        }
    });
    setText('#attendance-present-count', String(present));
    setText('#attendance-absent-count', String(absent));
    setText('#attendance-not-recorded-count', String(notRecorded));
}

function setupCalendar() {
    const calendarData = window.adminPageData && window.adminPageData.calendar ? window.adminPageData.calendar : null;
    const grid = document.getElementById('calendar-grid');
    if (!calendarData || !grid) {
        return;
    }

    const monthLabel = document.getElementById('calendar-month-label');
    const filterSelect = document.querySelector('[data-calendar-filter]');
    let currentMonth = new Date();
    currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth(), 1);

    const renderCalendar = () => {
        grid.innerHTML = '';
        ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].forEach(day => {
            const header = document.createElement('div');
            header.className = 'admin-calendar-day-name';
            header.textContent = day;
            grid.appendChild(header);
        });

        if (monthLabel) {
            monthLabel.textContent = currentMonth.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
        }

        const filterValue = filterSelect ? filterSelect.value : 'all';
        const firstDay = new Date(currentMonth.getFullYear(), currentMonth.getMonth(), 1);
        const startDay = new Date(firstDay);
        startDay.setDate(firstDay.getDate() - firstDay.getDay());

        for (let index = 0; index < 42; index++) {
            const cellDate = new Date(startDay);
            cellDate.setDate(startDay.getDate() + index);
            const cell = document.createElement('div');
            cell.className = 'admin-calendar-cell';
            if (cellDate.getMonth() !== currentMonth.getMonth()) {
                cell.classList.add('is-outside');
            }
            const today = new Date();
            if (cellDate.toDateString() === today.toDateString()) {
                cell.classList.add('is-today');
            }

            const dateLabel = document.createElement('div');
            dateLabel.className = 'admin-calendar-date';
            dateLabel.textContent = String(cellDate.getDate());
            cell.appendChild(dateLabel);

            const events = calendarData.events.filter(event => {
                const eventStart = stripTime(new Date(event.event_date));
                const eventEnd = event.end_date ? stripTime(new Date(event.end_date)) : stripTime(new Date(event.event_date));
                const currentDay = stripTime(cellDate);
                const matchesFilter = filterValue === 'all' || event.category === filterValue;
                return matchesFilter && currentDay >= eventStart && currentDay <= eventEnd;
            });

            events.forEach(event => {
                const pill = document.createElement('button');
                pill.type = 'button';
                pill.className = `admin-event-pill is-${event.category}`;
                pill.textContent = event.title;
                pill.title = `${event.title} (Click to edit)`;
                pill.addEventListener('click', () => {
                    if (window.adminCalendarEditor) {
                        window.adminCalendarEditor.openEditById(event.id);
                    }
                });
                cell.appendChild(pill);
            });

            grid.appendChild(cell);
        }
    };

    document.querySelector('[data-calendar-prev]')?.addEventListener('click', () => {
        currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() - 1, 1);
        renderCalendar();
    });
    document.querySelector('[data-calendar-next]')?.addEventListener('click', () => {
        currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1, 1);
        renderCalendar();
    });
    filterSelect?.addEventListener('change', renderCalendar);
    renderCalendar();
}

function initDashboardCharts() {
    if (typeof Chart === 'undefined' || !window.adminPageData || !window.adminPageData.dashboard) {
        return;
    }

    const { attendanceTrend, gradeEnrollment } = window.adminPageData.dashboard;
    const attendanceCanvas = document.getElementById('attendanceTrendChart');
    const gradeCanvas = document.getElementById('gradeEnrollmentChart');

    if (attendanceCanvas) {
        new Chart(attendanceCanvas, {
            type: 'line',
            data: {
                labels: attendanceTrend.labels,
                datasets: [
                    { label: 'Present', data: attendanceTrend.present, borderColor: '#2f9e44', backgroundColor: 'rgba(47,158,68,0.12)', tension: 0.3, fill: true },
                    { label: 'Absent', data: attendanceTrend.absent, borderColor: '#e03131', backgroundColor: 'rgba(224,49,49,0.12)', tension: 0.3, fill: true }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }

    if (gradeCanvas) {
        new Chart(gradeCanvas, {
            type: 'bar',
            data: {
                labels: gradeEnrollment.labels,
                datasets: [{ label: 'Students', data: gradeEnrollment.counts, backgroundColor: '#3b5bdb', borderRadius: 8 }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }
}

function initFinancialCharts() {
    if (typeof Chart === 'undefined' || !window.adminPageData || !window.adminPageData.financials) {
        return;
    }

    const { revenueChart, paymentBreakdown } = window.adminPageData.financials;
    const revenueCanvas = document.getElementById('revenueLineChart');
    const breakdownCanvas = document.getElementById('paymentBreakdownChart');

    if (revenueCanvas) {
        new Chart(revenueCanvas, {
            type: 'line',
            data: {
                labels: revenueChart.labels,
                datasets: [{ label: 'Collections', data: revenueChart.values, borderColor: '#3b5bdb', backgroundColor: 'rgba(59,91,219,0.12)', fill: true, tension: 0.3 }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }

    if (breakdownCanvas) {
        new Chart(breakdownCanvas, {
            type: 'doughnut',
            data: {
                labels: ['Paid', 'Pending', 'Upcoming'],
                datasets: [{ data: [paymentBreakdown.paid, paymentBreakdown.pending, paymentBreakdown.upcoming], backgroundColor: ['#2f9e44', '#f08c00', '#868e96'] }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }
}

function openModal(modal) {
    if (!modal) {
        return;
    }
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
}

function closeModal(modal) {
    if (!modal) {
        return;
    }
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
}

function setText(selector, value) {
    const element = document.querySelector(selector);
    if (element) {
        element.textContent = value;
    }
}

function initialsFromName(name) {
    const parts = String(name).trim().split(/\s+/);
    return `${(parts[0] || 'A')[0]}${(parts[1] || parts[0] || 'G')[0]}`.toUpperCase();
}

function stripTime(date) {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate());
}
