jQuery(function ($) {
    var IWMS_THEME_STORAGE_KEY = "iwms_theme";
    var IWMS_THEMES = ["corporate-blue", "emerald", "slate", "sunset", "graphite"];
    function safeStorageGet(key) {
        try { return window.localStorage.getItem(key); } catch (e) { return null; }
    }
    function safeStorageSet(key, value) {
        try { window.localStorage.setItem(key, value); } catch (e) {}
    }

    function applyTheme(theme) {
        var selected = IWMS_THEMES.indexOf(theme) >= 0 ? theme : "corporate-blue";
        var body = $("body");
        IWMS_THEMES.forEach(function (t) { body.removeClass("iwms-theme-" + t); });
        body.addClass("iwms-theme-" + selected);
        $("#iwms-theme-select").val(selected);
    }

    function initThemeSelector() {
        var saved = safeStorageGet(IWMS_THEME_STORAGE_KEY) || "corporate-blue";
        applyTheme(saved);
    }

    var iwmsCharts = {};
    var iwmsState = {
        resourceEmployees: [],
        payrollRows: [],
        overviewRange: { from: null, to: null },
        resourceRange: { from: null, to: null },
        payrollRange: { from: null, to: null }
    };
    var timerInterval = null;
    var runningLogId = null;
    var timerAccumulatedSeconds = 0;
    var timerStartedAtMs = null;

    function showMessage(text, type) {
        var cls = type || "info";
        var html = '<div class="alert alert-' + cls + ' alert-dismissible fade show" role="alert">' +
            text +
            '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
            '</div>';
        $("#dashboard-content").prepend(html);
    }

    function destroyChart(id) {
        if (iwmsCharts[id]) {
            iwmsCharts[id].destroy();
            delete iwmsCharts[id];
        }
    }

    function createChart(id, config) {
        var canvas = document.getElementById(id);
        if (!canvas || typeof Chart === "undefined") return;
        destroyChart(id);
        iwmsCharts[id] = new Chart(canvas, config);
    }

    function getTodayIso() {
        return new Date().toISOString().slice(0, 10);
    }

    function minusDaysIso(days) {
        var d = new Date();
        d.setDate(d.getDate() - days);
        return d.toISOString().slice(0, 10);
    }

    function initDateRanges() {
        if ($("#iwms-overview-from").length) {
            $("#iwms-overview-from").val(minusDaysIso(6));
            $("#iwms-overview-to").val(getTodayIso());
            iwmsState.overviewRange = { from: $("#iwms-overview-from").val(), to: $("#iwms-overview-to").val() };
        }
        if ($("#iwms-resource-from").length) {
            $("#iwms-resource-from").val(minusDaysIso(30));
            $("#iwms-resource-to").val(getTodayIso());
            iwmsState.resourceRange = { from: $("#iwms-resource-from").val(), to: $("#iwms-resource-to").val() };
        }
        if ($("#iwms-payroll-from").length) {
            $("#iwms-payroll-from").val(minusDaysIso(90));
            $("#iwms-payroll-to").val(getTodayIso());
            iwmsState.payrollRange = { from: $("#iwms-payroll-from").val(), to: $("#iwms-payroll-to").val() };
        }
    }

    function postAjax(payload, onSuccess, onError) {
        $.ajax({
            url: iwms_ajax.ajax_url,
            type: "POST",
            data: $.extend({ nonce: iwms_ajax.nonce }, payload),
            success: function (response) {
                if (response.success) {
                    onSuccess(response.data);
                    return;
                }
                if (typeof onError === "function") {
                    onError(response.data || "Request failed");
                    return;
                }
                showMessage(response.data || "Request failed", "danger");
            },
            error: function () {
                if (typeof onError === "function") {
                    onError("Network error. Please retry.");
                    return;
                }
                showMessage("Network error. Please retry.", "danger");
            }
        });
    }

    function buildSkeleton(lines) {
        var count = lines || 4;
        var html = '<div class="p-3">';
        for (var i = 0; i < count; i++) {
            html += '<div class="iwms-skeleton mb-2" style="height: 14px; width:' + (80 + (i % 3) * 8) + '%;"></div>';
        }
        html += "</div>";
        return html;
    }

    function formatDuration(seconds) {
        var sec = Math.max(0, parseInt(seconds, 10));
        var h = Math.floor(sec / 3600);
        var m = Math.floor((sec % 3600) / 60);
        var s = sec % 60;
        return String(h).padStart(2, "0") + ":" + String(m).padStart(2, "0") + ":" + String(s).padStart(2, "0");
    }

    function updateTimerDisplay() {
        if (!timerStartedAtMs) {
            $("#timer-display").text(formatDuration(timerAccumulatedSeconds));
            return;
        }
        var elapsed = Math.floor((Date.now() - timerStartedAtMs) / 1000);
        $("#timer-display").text(formatDuration(timerAccumulatedSeconds + elapsed));
    }

    function startTimerUI() {
        if (timerInterval) {
            clearInterval(timerInterval);
        }
        timerInterval = setInterval(updateTimerDisplay, 1000);
        updateTimerDisplay();
        $("#start-timer-btn, #resume-timer-btn").hide();
        $("#pause-timer-btn, #stop-timer-btn").show();
    }

    function pauseTimerUI() {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
        timerStartedAtMs = null;
        updateTimerDisplay();
        $("#pause-timer-btn").hide();
        $("#resume-timer-btn, #stop-timer-btn, #start-timer-btn").show();
    }

    function resetTimerUI() {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
        timerStartedAtMs = null;
        timerAccumulatedSeconds = 0;
        runningLogId = null;
        updateTimerDisplay();
        $("#pause-timer-btn, #resume-timer-btn, #stop-timer-btn").hide();
        $("#start-timer-btn").show();
    }

    function loadAttendanceData() {
        if (!$("#attendance-table").length) return;
        $("#attendance-table tbody").html('<tr><td colspan="5">' + buildSkeleton(3) + "</td></tr>");
        postAjax({ action: "iwms_get_attendance" }, function (rows) {
            var present = 0;
            var absent = 0;
            var leave = 0;
            var worked = 0;
            var html = "";
            rows.forEach(function (r) {
                var status = (r.status || "").toLowerCase();
                if (status === "present" || status === "auto_logout") present += 1;
                else if (status === "absent") absent += 1;
                else if (status === "leave") leave += 1;
                worked += Number(r.total_hours || 0);
                html += "<tr>";
                html += "<td>" + r.date + "</td>";
                html += "<td>" + (r.check_in ? r.check_in.split(" ")[1] : "-") + "</td>";
                html += "<td>" + (r.check_out ? r.check_out.split(" ")[1] : "-") + "</td>";
                html += "<td>" + (r.total_hours || 0) + "</td>";
                html += "<td>" + (r.status || "-") + "</td>";
                html += "</tr>";
            });
            $("#attendance-table tbody").html(html || "<tr><td colspan='5'>No attendance records.</td></tr>");
            $("#attendance-present-days").text(present);
            $("#attendance-absent-days").text(absent);
            $("#attendance-leave-days").text(leave);
            $("#attendance-worked-hours").text(worked.toFixed(1));

            if ($("#attendance-week-start").length) {
                renderAttendanceWeek(rows);
            }
        }, function (msg) {
            $("#attendance-table tbody").html("<tr><td colspan='5'>" + msg + "</td></tr>");
            $("#attendance-week-grid").html("<div class='p-3 text-muted'>" + msg + "</div>");
        });
    }

    function renderAttendanceWeek(rows) {
        var now = new Date();
        var day = now.getDay();
        var diff = day === 0 ? 6 : day - 1;
        var monday = new Date(now);
        monday.setDate(now.getDate() - diff);
        var sunday = new Date(monday);
        sunday.setDate(monday.getDate() + 6);

        if (!$("#attendance-week-start").val()) {
            $("#attendance-week-start").val(monday.toISOString().slice(0, 10));
        }
        if (!$("#attendance-week-end").val()) {
            $("#attendance-week-end").val(sunday.toISOString().slice(0, 10));
        }

        var start = $("#attendance-week-start").val();
        var end = $("#attendance-week-end").val();
        var mapped = {};
        rows.forEach(function (r) { mapped[r.date] = r; });

        var html = "";
        var cursor = new Date(start);
        var endDate = new Date(end);
        while (cursor <= endDate) {
            var iso = cursor.toISOString().slice(0, 10);
            var label = cursor.toLocaleDateString(undefined, { weekday: "short", day: "2-digit", month: "short" });
            var rec = mapped[iso];
            var hrs = rec ? Number(rec.total_hours || 0) : 0;
            var status = rec ? (rec.status || "absent") : "absent";
            var pct = Math.max(0, Math.min(100, (hrs / 9) * 100));
            var cls = status === "present" || status === "auto_logout" ? "ok" : (status === "leave" || status === "holiday" ? "leave" : "absent");

            html += '<div class="iwms-week-row">';
            html += '<div class="iwms-week-day">' + label + "</div>";
            html += '<div class="iwms-week-line"><span class="iwms-week-fill iwms-week-fill-' + cls + '" style="width:' + pct.toFixed(2) + '%"></span></div>';
            html += '<div class="iwms-week-hours">' + hrs.toFixed(2) + " hrs</div>";
            html += "</div>";

            cursor.setDate(cursor.getDate() + 1);
        }
        $("#attendance-week-grid").html(html || "<div class='p-3'>No records.</div>");
    }

    function loadTimeLogs() {
        if (!$("#timelogs-table").length) return;
        $("#timelogs-table tbody").html('<tr><td colspan="6">' + buildSkeleton(3) + "</td></tr>");
        postAjax({ action: "iwms_get_time_logs" }, function (rows) {
            var html = "";
            var dayTotalSeconds = 0;
            rows.forEach(function (log) {
                dayTotalSeconds += Number(log.total_seconds || 0);
                html += "<tr>";
                html += "<td>" + (log.task_name || "-") + "</td>";
                html += "<td>" + (log.project_name || "-") + "</td>";
                html += "<td>" + (log.start_time ? log.start_time.split(" ")[1] : "-") + "</td>";
                html += "<td>" + (log.end_time ? log.end_time.split(" ")[1] : "-") + "</td>";
                html += "<td>" + formatDuration(log.total_seconds || 0) + "</td>";
                html += "<td>" + (parseInt(log.billable, 10) ? "Yes" : "No") + "</td>";
                html += "</tr>";
            });
            $("#timelogs-table tbody").html(html || "<tr><td colspan='6'>No time logs found.</td></tr>");
            $("#timelog-day-total").text((dayTotalSeconds / 3600).toFixed(2) + " Hrs");
        }, function (msg) {
            $("#timelogs-table tbody").html("<tr><td colspan='6'>" + msg + "</td></tr>");
            $("#timelog-day-total").text("0.00 Hrs");
        });
    }

    function loadProjects() {
        if ($("#projects-list").length) {
            $("#projects-list").html(buildSkeleton(5));
        }
        postAjax({ action: "iwms_get_projects" }, function (projects) {
            if ($("#project-select").length) {
                var options = '<option value="">Select Project (Optional)</option>';
                projects.forEach(function (p) {
                    options += '<option value="' + p.id + '">' + p.name + "</option>";
                });
                $("#project-select").html(options);
            }

            if ($("#projects-list").length) {
                if (!projects.length) {
                    $("#projects-list").html("<p>No projects found.</p>");
                    return;
                }
                var html = '<div class="row">';
                projects.forEach(function (p) {
                    html += '<div class="col-md-6 mb-3"><div class="card"><div class="card-body">';
                    html += "<h5>" + (p.name || "Untitled") + "</h5>";
                    html += "<p>" + (p.description || "No description") + "</p>";
                    html += "<div><strong>Manager:</strong> " + (p.manager_name || "-") + "</div>";
                    html += "<div><strong>Team:</strong> " + (p.team_size || 0) + "</div>";
                    html += "<div><strong>Budget:</strong> $" + (p.budget || 0) + "</div>";
                    html += "<div><strong>Estimated Hours:</strong> " + (p.estimated_hours || 0) + "</div>";
                    html += "</div></div></div>";
                });
                html += "</div>";
                $("#projects-list").html(html);
            }
        }, function (msg) {
            if ($("#projects-list").length) $("#projects-list").html("<p>" + msg + "</p>");
            if ($("#project-select").length) $("#project-select").html('<option value="">Select Project (Optional)</option>');
        });
    }

    function loadMyLeaves() {
        if (!$("#my-leaves-list").length) return;
        $("#my-leaves-list").html(buildSkeleton(4));
        postAjax({ action: "iwms_get_leaves" }, function (rows) {
            var counters = { paid: 0, sick: 0, casual: 0, unpaid: 0 };
            var upcoming = [];
            var past = [];
            var today = new Date().toISOString().slice(0, 10);

            if (!rows.length) {
                $("#my-leaves-list").html("<p>No leave history found.</p>");
                $("#leave-upcoming-list").html("<p>No upcoming time off.</p>");
                $("#leave-past-list").html("<p>No past time off records.</p>");
                return;
            }
            var html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Type</th><th>From</th><th>To</th><th>Status</th><th>Approved By</th></tr></thead><tbody>';
            rows.forEach(function (r) {
                if (counters[r.leave_type] !== undefined && r.status === "approved") {
                    counters[r.leave_type] += 1;
                }
                if (r.start_date >= today) upcoming.push(r); else past.push(r);
                var statusClass = r.status === "approved" ? "success" : (r.status === "rejected" ? "danger" : "warning");
                html += "<tr>";
                html += "<td>" + r.leave_type + "</td>";
                html += "<td>" + r.start_date + "</td>";
                html += "<td>" + r.end_date + "</td>";
                html += '<td><span class="badge bg-' + statusClass + '">' + r.status + "</span></td>";
                html += "<td>" + (r.approver_name || "-") + "</td>";
                html += "</tr>";
            });
            html += "</tbody></table></div>";
            $("#my-leaves-list").html(html);
            $("#leave-paid-booked").text(counters.paid);
            $("#leave-sick-booked").text(counters.sick);
            $("#leave-casual-booked").text(counters.casual);
            $("#leave-unpaid-booked").text(counters.unpaid);
            renderLeaveCompactList("#leave-upcoming-list", upcoming.slice(0, 8), "No upcoming time off.");
            renderLeaveCompactList("#leave-past-list", past.slice(0, 8), "No past time off records.");
        }, function (msg) {
            $("#my-leaves-list").html("<p>" + msg + "</p>");
            $("#leave-upcoming-list").html("<p>" + msg + "</p>");
            $("#leave-past-list").html("<p>" + msg + "</p>");
        });
    }

    function renderLeaveCompactList(target, rows, emptyText) {
        if (!$(target).length) return;
        if (!rows.length) {
            $(target).html("<p>" + emptyText + "</p>");
            return;
        }
        var html = '<div class="list-group">';
        rows.forEach(function (r) {
            var statusClass = r.status === "approved" ? "success" : (r.status === "rejected" ? "danger" : "warning");
            html += '<div class="list-group-item d-flex justify-content-between align-items-start flex-wrap gap-2">';
            html += "<div><strong>" + r.leave_type + "</strong> • " + r.start_date + " to " + r.end_date + "<br><small>" + (r.reason || "") + "</small></div>";
            html += '<span class="badge bg-' + statusClass + '">' + r.status + "</span>";
            html += "</div>";
        });
        html += "</div>";
        $(target).html(html);
    }

    function loadPendingLeaves() {
        if (!$("#pending-leaves-list").length) return;
        $("#pending-leaves-list").html(buildSkeleton(4));
        postAjax({ action: "iwms_get_pending_leaves" }, function (rows) {
            if (!rows.length) {
                $("#pending-leaves-list").html("<p>No pending leave requests.</p>");
                return;
            }
            var html = '<div class="list-group">';
            rows.forEach(function (leave) {
                html += '<div class="list-group-item">';
                html += "<h6>" + leave.display_name + "</h6>";
                html += "<p>" + leave.leave_type + " from " + leave.start_date + " to " + leave.end_date + "</p>";
                html += "<p><small>" + (leave.reason || "") + "</small></p>";
                html += '<button class="btn btn-success btn-sm me-2 approve-leave" data-id="' + leave.id + '">Approve</button>';
                html += '<button class="btn btn-danger btn-sm reject-leave" data-id="' + leave.id + '">Reject</button>';
                html += "</div>";
            });
            html += "</div>";
            $("#pending-leaves-list").html(html);
        }, function (msg) {
            $("#pending-leaves-list").html("<p>" + msg + "</p>");
        });
    }

    function badgeCls(status) {
        if (status === "approved") return "success";
        if (status === "rejected") return "danger";
        return "warning";
    }

    function loadMyTimesheets() {
        if (!$("#my-timesheets-wrap").length) return;
        $("#my-timesheets-wrap").html(buildSkeleton(5));
        postAjax({ action: "iwms_get_my_timesheets" }, function (rows) {
            if (!rows.length) {
                $("#my-timesheets-wrap").html("<p>No timesheets submitted yet.</p>");
                return;
            }
            var html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Timesheet</th><th>Period</th><th>Submitted</th><th>Approved</th><th>Adjusted</th><th>Stage</th><th>Action</th></tr></thead><tbody>';
            rows.forEach(function (r) {
                var stage = (r.workflow_stage || "submitted").toLowerCase();
                var badge = stage === "adjusted" ? "primary" : (stage === "verified" ? "success" : (stage === "rejected" ? "danger" : "warning"));
                html += "<tr>";
                html += "<td>Timesheet (" + r.period_end + ")</td>";
                html += "<td>" + r.period_start + " to " + r.period_end + "</td>";
                html += "<td>" + Number(r.submitted_hours || 0).toFixed(2) + "h</td>";
                html += "<td>" + Number(r.final_hours || 0).toFixed(2) + "h</td>";
                html += "<td>" + Number(r.regularized_hours || 0).toFixed(2) + "h</td>";
                html += '<td><span class="badge bg-' + badge + '">' + stage + "</span></td>";
                html += '<td><button class="btn btn-sm btn-outline-primary view-timesheet-btn" data-id="' + r.id + '">View</button></td>';
                html += "</tr>";
            });
            html += "</tbody></table></div>";
            $("#my-timesheets-wrap").html(html);
        }, function (msg) {
            $("#my-timesheets-wrap").html("<p>" + msg + "</p>");
        });
    }

    function loadPendingTimesheets() {
        if (!$("#pending-timesheets-wrap").length) return;
        $("#pending-timesheets-wrap").html(buildSkeleton(5));
        postAjax({ action: "iwms_get_pending_timesheets" }, function (rows) {
            if (!rows.length) {
                $("#pending-timesheets-wrap").html("<p>No pending timesheets.</p>");
                return;
            }
            var html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Employee</th><th>Period</th><th>Submitted</th><th>Expected</th><th>Action</th></tr></thead><tbody>';
            rows.forEach(function (r) {
                html += "<tr>";
                html += "<td>" + (r.display_name || "-") + "</td>";
                html += "<td>" + r.period_start + " to " + r.period_end + "</td>";
                html += "<td>" + Number(r.submitted_hours || 0).toFixed(2) + "h</td>";
                html += "<td>" + Number(r.expected_hours || 0).toFixed(2) + "h</td>";
                html += '<td><button class="btn btn-sm btn-success me-1 approve-timesheet-btn" data-id="' + r.id + '">Verify</button>';
                html += '<button class="btn btn-sm btn-outline-danger reject-timesheet-btn" data-id="' + r.id + '">Reject</button></td>';
                html += "</tr>";
            });
            html += "</tbody></table></div>";
            $("#pending-timesheets-wrap").html(html);
        }, function (msg) {
            $("#pending-timesheets-wrap").html("<p>" + msg + "</p>");
        });
    }

    function loadRegularizationQueue() {
        if (!$("#regularization-timesheets-wrap").length) return;
        $("#regularization-timesheets-wrap").html(buildSkeleton(5));
        postAjax({ action: "iwms_get_regularization_queue" }, function (rows) {
            if (!rows.length) {
                $("#regularization-timesheets-wrap").html("<p>No records requiring regularization.</p>");
                return;
            }
            var html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Employee</th><th>Period</th><th>Submitted</th><th>Expected</th><th>Shortfall</th><th>Regularize</th></tr></thead><tbody>';
            rows.forEach(function (r) {
                var shortfall = Number(r.shortfall_hours || 0);
                html += "<tr>";
                html += "<td>" + (r.display_name || "-") + "</td>";
                html += "<td>" + r.period_start + " to " + r.period_end + "</td>";
                html += "<td>" + Number(r.submitted_hours || 0).toFixed(2) + "h</td>";
                html += "<td>" + Number(r.expected_hours || 0).toFixed(2) + "h</td>";
                html += "<td>" + shortfall.toFixed(2) + "h</td>";
                html += '<td><div class="input-group input-group-sm">';
                html += '<input type="number" step="0.25" min="0.25" max="' + shortfall.toFixed(2) + '" class="form-control regularize-hours" data-id="' + r.id + '" value="' + shortfall.toFixed(2) + '">';
                html += '<button class="btn btn-primary regularize-timesheet-btn" data-id="' + r.id + '">Adjust</button></div></td>';
                html += "</tr>";
            });
            html += "</tbody></table></div>";
            $("#regularization-timesheets-wrap").html(html);
        }, function (msg) {
            $("#regularization-timesheets-wrap").html("<p>" + msg + "</p>");
        });
    }

    function loadTimesheetDetail(id) {
        if (!$("#timesheet-detail-wrap").length) return;
        $("#timesheet-detail-wrap").html(buildSkeleton(8));
        postAjax({ action: "iwms_get_timesheet_detail", timesheet_id: id }, function (data) {
            var s = data.summary || {};
            var t = data.timesheet || {};
            var logs = data.logs || [];
            var stage = (data.workflow_stage || "submitted").toLowerCase();
            var stageCls = stage === "adjusted" ? "primary" : (stage === "verified" ? "success" : (stage === "rejected" ? "danger" : "warning"));

            var html = '<div class="iwms-timesheet-head mb-3">';
            html += '<div><h5 class="mb-1">' + (t.employee_name || "Employee") + " - Timesheet (" + t.period_end + ")</h5>";
            html += '<small class="text-muted">' + t.period_start + " to " + t.period_end + "</small></div>";
            html += '<span class="badge bg-' + stageCls + '">Stage: ' + stage + "</span></div>";
            html += '<div class="row g-3 mb-3">';
            html += '<div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Billable</h6><h3>' + Number(s.billable_hours || 0).toFixed(2) + "h</h3></div></div></div>";
            html += '<div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Non-Billable</h6><h3>' + Number(s.non_billable_hours || 0).toFixed(2) + "h</h3></div></div></div>";
            html += '<div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Submitted Hours</h6><h3>' + Number(s.submitted_hours || 0).toFixed(2) + "h</h3></div></div></div>";
            html += '<div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Approved Hours</h6><h3>' + Number(s.approved_hours || 0).toFixed(2) + "h</h3></div></div></div>";
            html += "</div>";

            html += '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Date</th><th>Project</th><th>Task</th><th>Type</th><th>From - To</th><th>Hours</th></tr></thead><tbody>';
            logs.forEach(function (l) {
                html += "<tr>";
                html += "<td>" + (l.date || "-") + "</td>";
                html += "<td>" + (l.project_name || "-") + "</td>";
                html += "<td>" + (l.task_name || "-") + "</td>";
                html += "<td>" + (parseInt(l.billable, 10) ? "Billable" : "Non-billable") + "</td>";
                html += "<td>" + (l.start_time ? l.start_time.split(" ")[1] : "-") + " - " + (l.end_time ? l.end_time.split(" ")[1] : "-") + "</td>";
                html += "<td>" + (Number(l.total_seconds || 0) / 3600).toFixed(2) + "</td>";
                html += "</tr>";
            });
            html += "</tbody></table></div>";

            $("#timesheet-detail-wrap").html(html);
        });
    }

    function loadHolidays() {
        if (!$("#holidays-list").length) return;
        var year = $("#holiday-year").val() || new Date().getFullYear();
        $("#holidays-list").html(buildSkeleton(4));
        postAjax({ action: "iwms_get_holidays", year: year }, function (rows) {
            if (!rows.length) {
                $("#holidays-list").html("<p>No holidays configured for " + year + ".</p>");
                return;
            }
            var canManage = $("#add-holiday-form").length > 0;
            var html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Date</th><th>Name</th><th>Type</th>';
            if (canManage) html += "<th></th>";
            html += "</tr></thead><tbody>";
            rows.forEach(function (h) {
                html += "<tr>";
                html += "<td>" + h.date + "</td>";
                html += "<td>" + h.name + "</td>";
                html += "<td>" + h.type + "</td>";
                if (canManage) {
                    html += '<td><button class="btn btn-sm btn-outline-danger delete-holiday-btn" data-id="' + h.id + '">Delete</button></td>';
                }
                html += "</tr>";
            });
            html += "</tbody></table></div>";
            $("#holidays-list").html(html);
        }, function (msg) {
            $("#holidays-list").html("<p>" + msg + "</p>");
        });
    }

    function loadResourceReport() {
        if (!$("#resource-table-wrap").length) return;
        var month = $("#resource-month").val();
        var year = $("#resource-year").val();
        var fromDate = $("#iwms-resource-from").val();
        var toDate = $("#iwms-resource-to").val();
        $("#resource-table-wrap").html(buildSkeleton(6));
        $("#resource-summary").html(buildSkeleton(2));

        postAjax({ action: "iwms_get_resource_report", month: month, year: year, from_date: fromDate, to_date: toDate }, function (data) {
            var employees = data.employees || [];
            iwmsState.resourceEmployees = employees;
            iwmsState.resourceRange = { from: fromDate, to: toDate };
            var under = employees.filter(function (r) { return r.capacity_status === "underutilized"; }).length;
            var over = employees.filter(function (r) { return r.capacity_status === "overloaded"; }).length;

            var summary = "";
            summary += '<div class="col-md-4"><div class="card iwms-kpi-card"><div class="card-body"><h6>Working Days</h6><h3>' + data.working_days + '</h3></div></div></div>';
            summary += '<div class="col-md-4"><div class="card iwms-kpi-card"><div class="card-body"><h6>Underutilized</h6><h3>' + under + '</h3></div></div></div>';
            summary += '<div class="col-md-4"><div class="card iwms-kpi-card"><div class="card-body"><h6>Overloaded</h6><h3>' + over + '</h3></div></div></div>';
            $("#resource-summary").html(summary);

            var html = '<div class="card-body iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Employee</th><th>Available</th><th>Logged</th><th>Utilization</th><th>Status</th></tr></thead><tbody>';
            employees.forEach(function (e) {
                html += "<tr>";
                html += "<td>" + e.display_name + "</td>";
                html += "<td>" + Number(e.available_hours).toFixed(2) + "</td>";
                html += "<td>" + Number(e.logged_hours).toFixed(2) + "</td>";
                html += "<td>" + Number(e.utilization_percent).toFixed(2) + "%</td>";
                html += '<td class="iwms-status-' + e.capacity_status + '">' + e.capacity_status + "</td>";
                html += "</tr>";
            });
            html += "</tbody></table></div>";
            $("#resource-table-wrap").html(html);
            renderResourceCharts(data);
        }, function (msg) {
            $("#resource-table-wrap").html("<div class='card-body'>" + msg + "</div>");
            $("#resource-summary").html("");
        });
    }

    function loadPayroll() {
        if (!$("#payroll-output").length) return;
        $("#payroll-output").html(buildSkeleton(5));
        postAjax({
            action: "iwms_get_payroll",
            month: $("#payroll-month").val(),
            year: $("#payroll-year").val()
        }, function (rows) {
            renderSimpleReportTable(rows, [
                { key: "display_name", label: "Employee" },
                { key: "base_salary", label: "Monthly Salary" },
                { key: "present_days", label: "Present Days" },
                { key: "working_days", label: "Working Days" },
                { key: "attendance_salary", label: "Attendance Payout" },
                { key: "billable_hours", label: "Billable Hours" },
                { key: "hourly_rate", label: "Hourly Rate" },
                { key: "unpaid_leaves", label: "Absent Days" },
                { key: "overtime", label: "Overtime Hours" },
                { key: "overtime_bonus", label: "Overtime Bonus" },
                { key: "total_salary", label: "Total Salary" }
            ], "#payroll-output");
            iwmsState.payrollRows = rows;
            loadPayrollCharts();
        }, function (msg) {
            $("#payroll-output").html("<div class='card-body'>" + msg + "</div>");
        });
    }

    function loadPeopleDirectory() {
        if (!$("#people-directory-wrap").length) return;
        $("#people-directory-wrap").html(buildSkeleton(6));
        postAjax({ action: "iwms_get_people_directory" }, function (rows) {
            if (!rows.length) {
                $("#people-directory-wrap").html("<p>No employees found.</p>");
                return;
            }
            var html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Department</th><th>Designation</th><th>Manager</th><th>Salary</th></tr></thead><tbody>';
            rows.forEach(function (r) {
                html += "<tr>";
                html += "<td>" + (r.display_name || "-") + "</td>";
                html += "<td>" + (r.email || "-") + "</td>";
                html += "<td>" + (r.role || "-") + "</td>";
                html += "<td>" + (r.department || "-") + "</td>";
                html += "<td>" + (r.designation || "-") + "</td>";
                html += "<td>" + (r.manager_name || "-") + "</td>";
                html += "<td>" + Number(r.salary || 0).toFixed(2) + "</td>";
                html += "</tr>";
            });
            html += "</tbody></table></div>";
            $("#people-directory-wrap").html(html);
        }, function (msg) {
            $("#people-directory-wrap").html("<p>" + msg + "</p>");
        });
    }

    function loadAnnouncements() {
        if (!$("#announcements-wrap").length) return;
        $("#announcements-wrap").html(buildSkeleton(5));
        postAjax({ action: "iwms_get_announcements" }, function (rows) {
            if (!rows.length) {
                $("#announcements-wrap").html("<p>No announcements yet.</p>");
                return;
            }
            var html = '<div class="list-group">';
            rows.forEach(function (a) {
                html += '<div class="list-group-item">';
                html += "<div class='d-flex justify-content-between align-items-start gap-2'>";
                html += "<div><h6 class='mb-1'>" + (a.title || "Announcement") + "</h6><p class='mb-1'>" + (a.message || "") + "</p>";
                html += "<small class='text-muted'>Audience: " + (a.audience || "all") + " • By " + (a.display_name || "-") + "</small></div>";
                html += "<small class='text-muted'>" + (a.created_at || "") + "</small></div>";
                html += "</div>";
            });
            html += "</div>";
            $("#announcements-wrap").html(html);
        }, function (msg) {
            $("#announcements-wrap").html("<p>" + msg + "</p>");
        });
    }

    function loadRequests() {
        if (!$("#requests-wrap").length) return;
        $("#requests-wrap").html(buildSkeleton(5));
        postAjax({ action: "iwms_get_requests" }, function (rows) {
            if (!rows.length) {
                $("#requests-wrap").html("<p>No requests found.</p>");
                return;
            }
            var canManage = $("#requests-wrap").closest(".card").find(".card-header h5").text().indexOf("All") === 0;
            var html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Employee</th><th>Type</th><th>Subject</th><th>Status</th><th>Details</th>';
            if (canManage) html += "<th>Update</th>";
            html += "</tr></thead><tbody>";
            rows.forEach(function (r) {
                html += "<tr>";
                html += "<td>" + (r.display_name || "-") + "</td>";
                html += "<td>" + (r.request_type || "-") + "</td>";
                html += "<td>" + (r.subject || "-") + "</td>";
                html += '<td><span class="badge bg-' + (r.status === "closed" ? "success" : (r.status === "in_progress" ? "primary" : "warning")) + '">' + (r.status || "open") + "</span></td>";
                html += "<td>" + (r.details || "-") + "</td>";
                if (canManage) {
                    html += '<td><div class="input-group input-group-sm">';
                    html += '<select class="form-select request-status" data-id="' + r.id + '">';
                    html += '<option value="open"' + (r.status === "open" ? " selected" : "") + '>Open</option>';
                    html += '<option value="in_progress"' + (r.status === "in_progress" ? " selected" : "") + '>In Progress</option>';
                    html += '<option value="closed"' + (r.status === "closed" ? " selected" : "") + '>Closed</option>';
                    html += "</select>";
                    html += '<button class="btn btn-outline-primary update-request-btn" data-id="' + r.id + '">Save</button></div></td>';
                }
                html += "</tr>";
            });
            html += "</tbody></table></div>";
            $("#requests-wrap").html(html);
        }, function (msg) {
            $("#requests-wrap").html("<p>" + msg + "</p>");
        });
    }

    function loadOverviewCharts() {
        if (!$("#iwms-overview-trend-chart").length) return;
        var fromDate = $("#iwms-overview-from").val();
        var toDate = $("#iwms-overview-to").val();
        iwmsState.overviewRange = { from: fromDate, to: toDate };
        postAjax({ action: "iwms_get_overview_chart", from_date: fromDate, to_date: toDate }, function (data) {
            createChart("iwms-overview-trend-chart", {
                type: "line",
                data: {
                    labels: data.trend_labels || [],
                    datasets: [{
                        label: "Hours",
                        data: data.trend_values || [],
                        fill: true,
                        tension: 0.35,
                        borderWidth: 2,
                        borderColor: "#2563eb",
                        backgroundColor: "rgba(37, 99, 235, 0.15)",
                        pointBackgroundColor: "#1d4ed8",
                        pointRadius: 4
                    }]
                },
                options: {
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true } },
                    onClick: function (event, elements, chart) {
                        if (!elements.length) return;
                        var idx = elements[0].index;
                        var label = chart.data.labels[idx];
                        var selectedDate = resolveDateFromLabel(label, iwmsState.overviewRange.from, idx);
                        loadOverviewDrilldown({ selected_date: selectedDate });
                    }
                }
            });

            createChart("iwms-overview-billable-chart", {
                type: "doughnut",
                data: {
                    labels: ["Billable", "Non-Billable"],
                    datasets: [{
                        data: [data.billable_hours || 0, data.non_billable_hours || 0],
                        backgroundColor: ["#2563eb", "#94a3b8"]
                    }]
                },
                options: {
                    plugins: { legend: { position: "bottom" } },
                    onClick: function (event, elements) {
                        if (!elements.length) return;
                        var idx = elements[0].index;
                        loadOverviewDrilldown({ billable: idx === 0 ? 1 : 0 });
                    }
                }
            });
        });
    }

    function resolveDateFromLabel(label, fromDate, index) {
        if (!fromDate) return null;
        var d = new Date(fromDate + "T00:00:00");
        d.setDate(d.getDate() + index);
        return d.toISOString().slice(0, 10);
    }

    function loadOverviewDrilldown(options) {
        if (!$("#iwms-overview-drilldown").length) return;
        var payload = {
            action: "iwms_get_chart_drilldown",
            scope: "overview",
            from_date: iwmsState.overviewRange.from,
            to_date: iwmsState.overviewRange.to
        };
        if (options && options.selected_date) payload.selected_date = options.selected_date;
        if (options && typeof options.billable !== "undefined") payload.billable = options.billable;
        $("#iwms-overview-drilldown").html(buildSkeleton(5));
        postAjax(payload, function (data) {
            renderDrilldownTable("#iwms-overview-drilldown", data.rows || [], [
                { key: "date", label: "Date" },
                { key: "project_name", label: "Project" },
                { key: "task_name", label: "Task" },
                { key: "billable", label: "Billable", transform: function (v) { return parseInt(v, 10) ? "Yes" : "No"; } },
                { key: "total_seconds", label: "Duration", transform: function (v) { return formatDuration(v); } }
            ]);
        });
    }

    function renderResourceCharts(data) {
        var employees = data.employees || [];
        var under = employees.filter(function (r) { return r.capacity_status === "underutilized"; }).length;
        var balanced = employees.filter(function (r) { return r.capacity_status === "balanced"; }).length;
        var over = employees.filter(function (r) { return r.capacity_status === "overloaded"; }).length;

        createChart("iwms-resource-distribution-chart", {
            type: "doughnut",
            data: {
                labels: ["Underutilized", "Balanced", "Overloaded"],
                datasets: [{
                    data: [under, balanced, over],
                    backgroundColor: ["#f59e0b", "#16a34a", "#ef4444"]
                }]
            },
            options: {
                plugins: { legend: { position: "bottom" } },
                onClick: function (event, elements, chart) {
                    if (!elements.length) return;
                    var idx = elements[0].index;
                    var statusMap = ["underutilized", "balanced", "overloaded"];
                    var selectedStatus = statusMap[idx];
                    var filtered = employees.filter(function (e) { return e.capacity_status === selectedStatus; });
                    renderDrilldownTable("#iwms-resource-drilldown", filtered, [
                        { key: "display_name", label: "Employee" },
                        { key: "available_hours", label: "Available Hrs" },
                        { key: "logged_hours", label: "Logged Hrs" },
                        { key: "utilization_percent", label: "Utilization %", transform: function (v) { return Number(v).toFixed(2) + "%"; } },
                        { key: "capacity_status", label: "Status" }
                    ]);
                }
            }
        });

        createChart("iwms-resource-utilization-chart", {
            type: "bar",
            data: {
                labels: employees.map(function (e) { return e.display_name; }),
                datasets: [{
                    label: "Utilization %",
                    data: employees.map(function (e) { return Number(e.utilization_percent || 0).toFixed(2); }),
                    backgroundColor: "#3b82f6"
                }]
            },
            options: {
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, max: 120 } },
                onClick: function (event, elements, chart) {
                    if (!elements.length) return;
                    var idx = elements[0].index;
                    var row = employees[idx];
                    if (!row) return;
                    loadResourceDrilldown(row.user_id, row.display_name);
                }
            }
        });
    }

    function loadPayrollCharts() {
        if (!$("#iwms-payroll-trend-chart").length) return;
        var fromDate = $("#iwms-payroll-from").val();
        var toDate = $("#iwms-payroll-to").val();
        iwmsState.payrollRange = { from: fromDate, to: toDate };
        postAjax({
            action: "iwms_get_payroll_chart",
            from_date: fromDate,
            to_date: toDate
        }, function (data) {
            iwmsState.payrollRows = data.rows || [];
            var labels = data.trend_labels || [];
            var salaries = data.trend_values || [];

            createChart("iwms-payroll-trend-chart", {
                type: "bar",
                data: {
                    labels: labels,
                    datasets: [{
                        label: "Total Salary",
                        data: salaries,
                        backgroundColor: "#10b981"
                    }]
                },
                options: {
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true } },
                    onClick: function (event, elements, chart) {
                        if (!elements.length) return;
                        var idx = elements[0].index;
                        loadPayrollDrilldownByMonth(chart.data.labels[idx]);
                    }
                }
            });

            createChart("iwms-payroll-top-chart", {
                type: "doughnut",
                data: {
                    labels: data.top_labels || [],
                    datasets: [{
                        data: data.top_values || [],
                        backgroundColor: ["#2563eb", "#0ea5e9", "#22c55e", "#f59e0b", "#ef4444", "#8b5cf6", "#14b8a6", "#ef4444"]
                    }]
                },
                options: {
                    plugins: { legend: { position: "bottom" } },
                    onClick: function (event, elements, chart) {
                        if (!elements.length) return;
                        var idx = elements[0].index;
                        loadPayrollDrilldownByUser(chart.data.labels[idx]);
                    }
                }
            });
        });
    }

    function renderDrilldownTable(target, rows, columns) {
        if (!rows.length) {
            $(target).html('<div class="card-body">No records for selected filter.</div>');
            return;
        }
        var html = '<div class="card-body iwms-table-wrap"><table class="table table-striped"><thead><tr>';
        columns.forEach(function (col) { html += "<th>" + col.label + "</th>"; });
        html += "</tr></thead><tbody>";
        rows.forEach(function (row) {
            html += "<tr>";
            columns.forEach(function (col) {
                var value = row[col.key];
                if (col.transform) value = col.transform(value, row);
                html += "<td>" + (value === undefined || value === null ? "-" : value) + "</td>";
            });
            html += "</tr>";
        });
        html += "</tbody></table></div>";
        $(target).html(html);
    }

    function loadResourceDrilldown(userId, name) {
        if (!$("#iwms-resource-drilldown").length) return;
        $("#iwms-resource-drilldown").html(buildSkeleton(4));
        postAjax({
            action: "iwms_get_chart_drilldown",
            scope: "resource",
            user_id: userId,
            from_date: iwmsState.resourceRange.from,
            to_date: iwmsState.resourceRange.to
        }, function (data) {
            renderDrilldownTable("#iwms-resource-drilldown", data.rows || [], [
                { key: "date", label: "Date" },
                { key: "project_name", label: "Project" },
                { key: "task_name", label: "Task" },
                { key: "total_seconds", label: "Duration", transform: function (v) { return formatDuration(v); } }
            ]);
            $("#iwms-resource-drilldown .card-body").prepend('<h6 class="mb-2">Details: ' + name + '</h6>');
        });
    }

    function loadPayrollDrilldownByUser(name) {
        var rows = (iwmsState.payrollRows || []).filter(function (r) { return r.display_name === name; });
        renderDrilldownTable("#iwms-payroll-drilldown", rows, [
            { key: "display_name", label: "Employee" },
            { key: "month", label: "Month" },
            { key: "year", label: "Year" },
            { key: "total_salary", label: "Total Salary" }
        ]);
    }

    function loadPayrollDrilldownByMonth(monthLabel) {
        var rows = (iwmsState.payrollRows || []).filter(function (r) {
            var m = String(r.month).padStart(2, "0");
            var y = String(r.year);
            return (y + "-" + m) === monthLabel;
        });
        renderDrilldownTable("#iwms-payroll-drilldown", rows, [
            { key: "display_name", label: "Employee" },
            { key: "base_salary", label: "Monthly Salary" },
            { key: "attendance_salary", label: "Attendance Payout" },
            { key: "billable_hours", label: "Billable Hours" },
            { key: "total_salary", label: "Total Salary" }
        ]);
    }

    function exportChart(chartId, format) {
        var chart = iwmsCharts[chartId];
        if (!chart) return;
        var fileName = chartId + "-" + new Date().toISOString().slice(0, 10);
        var image = chart.toBase64Image("image/png", 1);
        if (format === "png") {
            var link = document.createElement("a");
            link.href = image;
            link.download = fileName + ".png";
            link.click();
            return;
        }
        if (format === "pdf" && window.jspdf && window.jspdf.jsPDF) {
            var pdf = new window.jspdf.jsPDF("landscape", "pt", "a4");
            pdf.addImage(image, "PNG", 30, 30, 780, 430);
            pdf.save(fileName + ".pdf");
        }
    }

    function renderDailyReport(data) {
        var logs = data.time_logs || [];
        var attendance = data.attendance || [];
        var html = '<div class="card-body"><h5>Daily Time Logs</h5><div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>User</th><th>Project</th><th>Task</th><th>Hours</th></tr></thead><tbody>';
        logs.forEach(function (l) {
            html += "<tr><td>" + l.display_name + "</td><td>" + (l.project_name || "-") + "</td><td>" + l.task_name + "</td><td>" + Number(l.total_seconds / 3600).toFixed(2) + "</td></tr>";
        });
        html += "</tbody></table></div>";
        html += '<h5 class="mt-4">Daily Attendance</h5><div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>User</th><th>Status</th><th>Total Hours</th></tr></thead><tbody>';
        attendance.forEach(function (a) {
            html += "<tr><td>" + a.display_name + "</td><td>" + a.status + "</td><td>" + (a.total_hours || 0) + "</td></tr>";
        });
        html += "</tbody></table></div></div>";
        $("#reports-output").html(html);
    }

    function renderSimpleReportTable(rows, columns, target) {
        var html = '<div class="card-body iwms-table-wrap"><table class="table table-striped"><thead><tr>';
        columns.forEach(function (c) { html += "<th>" + c.label + "</th>"; });
        html += "</tr></thead><tbody>";
        rows.forEach(function (row) {
            html += "<tr>";
            columns.forEach(function (c) {
                var value = row[c.key];
                html += "<td>" + (value === null || value === undefined ? "-" : value) + "</td>";
            });
            html += "</tr>";
        });
        html += "</tbody></table></div>";
        $(target).html(html);
    }

    function loadOverviewActivities() {
        if (!$("#iwms-overview-activity-list").length) return;
        $("#iwms-overview-activity-list").html(buildSkeleton(4));

        postAjax({ action: "iwms_get_time_logs" }, function (logs) {
            var latest = (logs || []).slice(0, 6);
            if (!latest.length) {
                $("#iwms-overview-activity-list").html("<p>No recent activities found.</p>");
                return;
            }
            var html = '<div class="list-group list-group-flush">';
            latest.forEach(function (l) {
                var mins = Math.round((Number(l.total_seconds || 0) / 60));
                html += '<div class="list-group-item px-0">';
                html += '<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">';
                html += '<div><strong>' + (l.task_name || "Task") + '</strong><div class="text-muted small">' + (l.project_name || "No Project") + " • " + (l.date || "") + "</div></div>";
                html += '<span class="badge bg-light text-dark">' + mins + " mins</span>";
                html += "</div></div>";
            });
            html += "</div>";
            $("#iwms-overview-activity-list").html(html);
        });
    }

    function initCurrentSection() {
        initDateRanges();
        if ($("#timesheet-start").length && !$("#timesheet-start").val()) {
            var now = new Date();
            var day = now.getDay();
            var diff = day === 0 ? 6 : day - 1;
            var monday = new Date(now);
            monday.setDate(now.getDate() - diff);
            $("#timesheet-start").val(monday.toISOString().slice(0, 10));
            $("#timesheet-end").val(now.toISOString().slice(0, 10));
        }
        if ($("#manual-date").length && !$("#manual-date").val()) {
            $("#manual-date").val(new Date().toISOString().slice(0, 10));
        }
        loadAttendanceData();
        loadTimeLogs();
        loadProjects();
        loadMyTimesheets();
        loadPendingTimesheets();
        loadRegularizationQueue();
        loadPendingLeaves();
        loadMyLeaves();
        loadHolidays();
        if ($("#resource-table-wrap").length) {
            loadResourceReport();
        }
        if ($("#payroll-output").length) {
            loadPayroll();
        }
        loadOverviewActivities();
        loadOverviewCharts();
        syncRunningTimerState();
        loadPeopleDirectory();
        loadAnnouncements();
        loadRequests();
    }

    function syncRunningTimerState() {
        if (!$("#timer-display").length) return;
        postAjax({ action: "iwms_get_running_timer" }, function (timer) {
            if (!timer || !timer.id) {
                resetTimerUI();
                return;
            }

            runningLogId = timer.id;
            timerAccumulatedSeconds = parseInt(timer.total_seconds || 0, 10);

            if (timer.status === "running") {
                timerStartedAtMs = Date.parse(timer.start_time.replace(" ", "T"));
                if (!timerStartedAtMs || Number.isNaN(timerStartedAtMs)) {
                    timerStartedAtMs = Date.now();
                }
                startTimerUI();
            } else {
                pauseTimerUI();
            }
        });
    }

    $(document).on("click", "#check-in-btn", function () {
        postAjax({ action: "iwms_check_in" }, function () {
            $("#attendance-status").html('<div class="alert alert-success">Checked in successfully.</div>');
            loadAttendanceData();
        });
    });

    $(document).on("click", "#check-out-btn", function () {
        postAjax({ action: "iwms_check_out" }, function (data) {
            $("#attendance-status").html('<div class="alert alert-success">Checked out. Total hours: ' + data.total_hours + ".</div>");
            loadAttendanceData();
        });
    });

    $(document).on("click", "#start-timer-btn", function () {
        var taskName = $("#task-name").val();
        if (!taskName) {
            showMessage("Task name is required to start timer.", "warning");
            return;
        }
        postAjax({
            action: "iwms_start_timer",
            project_id: $("#project-select").val(),
            task_name: taskName,
            description: $("#task-description").val(),
            billable: $("#billable-check").is(":checked") ? 1 : 0
        }, function (data) {
            runningLogId = data.log_id;
            timerAccumulatedSeconds = 0;
            timerStartedAtMs = Date.now();
            startTimerUI();
            loadTimeLogs();
        });
    });

    $(document).on("click", "#pause-timer-btn", function () {
        postAjax({ action: "iwms_pause_timer", log_id: runningLogId }, function (data) {
            timerAccumulatedSeconds = parseInt(data.total_seconds, 10) || timerAccumulatedSeconds;
            pauseTimerUI();
        });
    });

    $(document).on("click", "#resume-timer-btn", function () {
        postAjax({ action: "iwms_resume_timer", log_id: runningLogId }, function (data) {
            runningLogId = data.log_id;
            timerAccumulatedSeconds = parseInt(data.total_seconds, 10) || 0;
            timerStartedAtMs = Date.now();
            startTimerUI();
        });
    });

    $(document).on("click", "#stop-timer-btn", function () {
        postAjax({ action: "iwms_stop_timer", log_id: runningLogId }, function () {
            resetTimerUI();
            loadTimeLogs();
        });
    });

    $(document).on("click", "#manual-log-btn", function () {
        if (!$("#manual-date").val() || !$("#manual-start").val() || !$("#manual-end").val() || !$("#task-name").val()) {
            showMessage("Date, start, end time and task are required.", "warning");
            return;
        }
        postAjax({
            action: "iwms_log_manual_time",
            date: $("#manual-date").val(),
            start_time: $("#manual-start").val(),
            end_time: $("#manual-end").val(),
            task_name: $("#task-name").val(),
            project_id: $("#project-select").val(),
            description: $("#task-description").val(),
            billable: $("#billable-check").is(":checked") ? 1 : 0
        }, function () {
            loadTimeLogs();
            loadOverviewActivities();
            showMessage("Time log saved.", "success");
        });
    });

    $(document).on("submit", "#manual-time-form", function (e) {
        e.preventDefault();
        postAjax({
            action: "iwms_log_manual_time",
            date: $("#manual-date").val(),
            start_time: $("#manual-start").val(),
            end_time: $("#manual-end").val(),
            task_name: $("#task-name").val(),
            project_id: $("#project-select").val(),
            description: $("#task-description").val(),
            billable: $("#billable-check").is(":checked") ? 1 : 0
        }, function () {
            $("#manual-time-form")[0].reset();
            loadTimeLogs();
            showMessage("Manual log added successfully.", "success");
        });
    });
    $(document).on("change", "#attendance-week-start, #attendance-week-end", loadAttendanceData);

    $(document).on("submit", "#leave-request-form", function (e) {
        e.preventDefault();
        postAjax({
            action: "iwms_request_leave",
            leave_type: $("#leave-type").val(),
            start_date: $("#start-date").val(),
            end_date: $("#end-date").val(),
            reason: $("#leave-reason").val()
        }, function () {
            $("#leave-request-form")[0].reset();
            loadMyLeaves();
            showMessage("Leave request submitted.", "success");
        });
    });

    $(document).on("click", "#submit-timesheet-btn", function () {
        var start = $("#timesheet-start").val();
        var end = $("#timesheet-end").val();
        if (!start || !end) {
            showMessage("Select timesheet period start and end dates.", "warning");
            return;
        }
        postAjax({ action: "iwms_submit_timesheet", period_start: start, period_end: end }, function (msg) {
            showMessage(msg, "success");
            loadMyTimesheets();
            loadPendingTimesheets();
        });
    });

    $(document).on("click", ".approve-timesheet-btn", function () {
        var id = $(this).data("id");
        var comment = prompt("Approval comment (optional):", "");
        if (comment === null) return;
        postAjax({ action: "iwms_pm_approve_timesheet", timesheet_id: id, comment: comment }, function (msg) {
            showMessage(msg, "success");
            loadPendingTimesheets();
            loadMyTimesheets();
            loadRegularizationQueue();
        });
    });

    $(document).on("click", ".reject-timesheet-btn", function () {
        var id = $(this).data("id");
        var comment = prompt("Reason for rejection:");
        if (comment === null) return;
        if (!comment.trim()) {
            showMessage("Rejection comment is required.", "warning");
            return;
        }
        postAjax({ action: "iwms_pm_reject_timesheet", timesheet_id: id, comment: comment }, function (msg) {
            showMessage(msg, "warning");
            loadPendingTimesheets();
            loadMyTimesheets();
        });
    });

    $(document).on("click", ".regularize-timesheet-btn", function () {
        var id = $(this).data("id");
        var hours = $('.regularize-hours[data-id=\"' + id + '\"]').val();
        var reason = prompt("Reason for regularization:");
        if (reason === null) return;
        if (!reason.trim()) {
            showMessage("Regularization reason is required.", "warning");
            return;
        }
        postAjax({ action: "iwms_regularize_timesheet", timesheet_id: id, hours: hours, reason: reason }, function (msg) {
            showMessage(msg, "success");
            loadRegularizationQueue();
            loadMyTimesheets();
            loadTimesheetDetail(id);
        });
    });

    $(document).on("click", ".view-timesheet-btn", function () {
        loadTimesheetDetail($(this).data("id"));
    });

    $(document).on("click", ".approve-leave", function () {
        var leaveId = $(this).data("id");
        postAjax({ action: "iwms_approve_leave", leave_id: leaveId }, function () {
            loadPendingLeaves();
            showMessage("Leave approved.", "success");
        });
    });

    $(document).on("click", ".reject-leave", function () {
        var leaveId = $(this).data("id");
        var reason = prompt("Reason for rejection:");
        if (reason === null) return;
        postAjax({ action: "iwms_reject_leave", leave_id: leaveId, reason: reason }, function () {
            loadPendingLeaves();
            showMessage("Leave rejected.", "warning");
        });
    });

    $(document).on("submit", "#create-project-form", function (e) {
        e.preventDefault();
        postAjax({
            action: "iwms_create_project",
            name: $("#project-name").val(),
            manager_id: $("#project-manager").val(),
            budget: $("#project-budget").val(),
            estimated_hours: $("#project-hours").val(),
            description: $("#project-description").val(),
            start_date: $("#project-start").val(),
            end_date: $("#project-end").val()
        }, function () {
            $("#create-project-form")[0].reset();
            loadProjects();
            showMessage("Project created successfully.", "success");
        });
    });

    $(document).on("submit", "#create-employee-form", function (e) {
        e.preventDefault();
        postAjax({
            action: "iwms_create_employee",
            first_name: $("#emp-first-name").val(),
            last_name: $("#emp-last-name").val(),
            email: $("#emp-email").val(),
            role: $("#emp-role").val(),
            department: $("#emp-department").val(),
            designation: $("#emp-designation").val(),
            manager_id: $("#emp-manager-id").val(),
            monthly_salary: $("#emp-salary").val()
        }, function (data) {
            $("#create-employee-form")[0].reset();
            $("#create-employee-result").text("Login: " + data.login + " | Temporary Password: " + data.password);
            loadPeopleDirectory();
            showMessage(data.message, "success");
        });
    });

    $(document).on("submit", "#announcement-form", function (e) {
        e.preventDefault();
        postAjax({
            action: "iwms_create_announcement",
            title: $("#announcement-title").val(),
            message: $("#announcement-message").val(),
            audience: $("#announcement-audience").val()
        }, function (msg) {
            $("#announcement-form")[0].reset();
            loadAnnouncements();
            showMessage(msg, "success");
        });
    });

    $(document).on("submit", "#request-form", function (e) {
        e.preventDefault();
        postAjax({
            action: "iwms_submit_request",
            request_type: $("#request-type").val(),
            subject: $("#request-subject").val(),
            details: $("#request-details").val()
        }, function (msg) {
            $("#request-form")[0].reset();
            loadRequests();
            showMessage(msg, "success");
        });
    });

    $(document).on("click", ".update-request-btn", function () {
        var id = $(this).data("id");
        var status = $('.request-status[data-id=\"' + id + '\"]').val();
        var note = prompt("Optional handling note:");
        if (note === null) note = "";
        postAjax({ action: "iwms_update_request_status", request_id: id, status: status, note: note }, function (msg) {
            loadRequests();
            showMessage(msg, "success");
        });
    });

    $(document).on("submit", "#add-holiday-form", function (e) {
        e.preventDefault();
        postAjax({
            action: "iwms_add_holiday",
            date: $("#holiday-date").val(),
            name: $("#holiday-name").val(),
            type: $("#holiday-type").val()
        }, function () {
            $("#add-holiday-form")[0].reset();
            loadHolidays();
            showMessage("Holiday saved.", "success");
        });
    });

    $(document).on("change", "#holiday-year", loadHolidays);
    $(document).on("click", ".delete-holiday-btn", function () {
        var id = $(this).data("id");
        postAjax({ action: "iwms_delete_holiday", holiday_id: id }, function () {
            loadHolidays();
            showMessage("Holiday deleted.", "success");
        });
    });

    $(document).on("click", "#load-resource-btn", loadResourceReport);
    $(document).on("click", "#iwms-overview-range-apply", loadOverviewCharts);
    $(document).on("click", "#iwms-resource-range-apply", loadResourceReport);
    $(document).on("click", "#iwms-payroll-range-apply", loadPayrollCharts);
    $(document).on("click", "#load-payroll-btn", loadPayroll);
    $(document).on("click", "#generate-payroll-btn", function () {
        postAjax({
            action: "iwms_generate_payroll",
            month: $("#payroll-month").val(),
            year: $("#payroll-year").val()
        }, function (msg) {
            showMessage(msg, "success");
            loadPayroll();
        });
    });
    $(document).on("iwms:section-loaded", function () {
        initCurrentSection();
    });
    $(document).on("click", ".iwms-export-chart", function () {
        exportChart($(this).data("chart-id"), $(this).data("format"));
    });

    $(document).on("change", "#iwms-theme-select", function () {
        var theme = $(this).val();
        applyTheme(theme);
        safeStorageSet(IWMS_THEME_STORAGE_KEY, theme);
    });

    $(document).on("click", "#load-daily-report-btn", function () {
        postAjax({ action: "iwms_get_daily_report", date: $("#report-date").val() }, renderDailyReport);
    });

    $(document).on("click", "#load-monthly-report-btn", function () {
        postAjax({ action: "iwms_get_monthly_report", month: $("#report-month").val(), year: $("#report-year").val() }, function (rows) {
            renderSimpleReportTable(rows, [
                { key: "display_name", label: "User" },
                { key: "billable_hours", label: "Billable Hours" },
                { key: "non_billable_hours", label: "Non-Billable Hours" },
                { key: "working_days", label: "Working Days" },
                { key: "avg_daily_hours", label: "Avg Daily Hours" }
            ], "#reports-output");
        });
    });

    $(document).on("click", "#load-project-report-btn", function () {
        postAjax({ action: "iwms_get_project_performance_report", month: $("#report-month").val(), year: $("#report-year").val() }, function (rows) {
            renderSimpleReportTable(rows, [
                { key: "project_name", label: "Project" },
                { key: "manager_name", label: "Manager" },
                { key: "logged_hours", label: "Logged" },
                { key: "estimated_hours", label: "Estimated" },
                { key: "remaining_hours", label: "Remaining" },
                { key: "burn_rate", label: "Burn Rate %" }
            ], "#reports-output");
        });
    });

    $(document).on("click", "#load-payroll-report-btn", function () {
        postAjax({ action: "iwms_get_payroll_summary_report", month: $("#report-month").val(), year: $("#report-year").val() }, function (rows) {
            renderSimpleReportTable(rows, [
                { key: "display_name", label: "Employee" },
                { key: "base_salary", label: "Monthly Salary" },
                { key: "billable_hours", label: "Billable Hours" },
                { key: "hourly_rate", label: "Hourly Rate" },
                { key: "unpaid_leaves", label: "Absent Days" },
                { key: "overtime", label: "Overtime Hours" },
                { key: "total_salary", label: "Total Salary" }
            ], "#reports-output");
        });
    });

    initThemeSelector();
    initCurrentSection();
});
