<?php
class IWMS_Dashboard
{
    public function __construct()
    {
        add_shortcode('iwms_dashboard', array($this, 'render_dashboard'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_iwms_load_section', array($this, 'load_section'));
        add_filter('body_class', array($this, 'add_dashboard_body_class'));
        add_action('wp_head', array($this, 'print_fullscreen_layout_css'), 99);
        add_action('template_redirect', array($this, 'maybe_require_login'), 1);
        add_action('template_redirect', array($this, 'maybe_hide_admin_bar'));
    }

    private function is_dashboard_shortcode_page()
    {
        if (is_admin() || !is_singular()) {
            return false;
        }

        global $post;
        if (!$post || !isset($post->post_content)) {
            return false;
        }

        return has_shortcode($post->post_content, 'iwms_dashboard');
    }

    public function add_dashboard_body_class($classes)
    {
        if ($this->is_dashboard_shortcode_page()) {
            $classes[] = 'iwms-fullscreen-page';
        }
        return $classes;
    }

    public function maybe_hide_admin_bar()
    {
        if ($this->is_dashboard_shortcode_page()) {
            show_admin_bar(false);
        }
    }

    public function maybe_require_login()
    {
        if (!$this->is_dashboard_shortcode_page() || is_user_logged_in()) {
            return;
        }

        nocache_headers();
        $current_url = (is_ssl() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        wp_safe_redirect(wp_login_url($current_url));
        exit;
    }

    public function print_fullscreen_layout_css()
    {
        if (!$this->is_dashboard_shortcode_page()) {
            return;
        }
        ?>
        <style id="iwms-fullscreen-layout">
            body.iwms-fullscreen-page #wpadminbar,
            body.iwms-fullscreen-page #masthead,
            body.iwms-fullscreen-page #colophon,
            body.iwms-fullscreen-page .site-header,
            body.iwms-fullscreen-page .site-footer,
            body.iwms-fullscreen-page .entry-title,
            body.iwms-fullscreen-page .page-title,
            body.iwms-fullscreen-page .wp-block-post-title,
            body.iwms-fullscreen-page .post-title,
            body.iwms-fullscreen-page .page-header,
            body.iwms-fullscreen-page .entry-header,
            body.iwms-fullscreen-page .entry-footer,
            body.iwms-fullscreen-page .post-navigation,
            body.iwms-fullscreen-page .comments-area {
                display: none !important;
            }

            body.iwms-fullscreen-page,
            body.iwms-fullscreen-page #page,
            body.iwms-fullscreen-page .site,
            body.iwms-fullscreen-page .site-content,
            body.iwms-fullscreen-page .content-area,
            body.iwms-fullscreen-page .site-main,
            body.iwms-fullscreen-page .entry-content {
                margin: 0 !important;
                padding: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
            }

            body.iwms-fullscreen-page .iwms-dashboard.container-fluid {
                min-height: 100vh;
                padding: 24px !important;
            }
        </style>
        <?php
    }

    public function enqueue_scripts()
    {
        $css_path = IWMS_PATH . 'assets/css/dashboard.css';
        $js_path = IWMS_PATH . 'assets/js/dashboard.js';
        $css_ver = file_exists($css_path) ? filemtime($css_path) : IWMS_VERSION;
        $js_ver = file_exists($js_path) ? filemtime($js_path) : IWMS_VERSION;

        wp_enqueue_style('iwms-fonts', 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap', array(), IWMS_VERSION);
        wp_enqueue_style('iwms-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css');
        wp_enqueue_style('iwms-bootstrap-icons', 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css', array(), IWMS_VERSION);
        wp_enqueue_style('iwms-dashboard-style', IWMS_URL . 'assets/css/dashboard.css', array('iwms-fonts', 'iwms-bootstrap'), $css_ver);
        wp_enqueue_script('iwms-chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js', array(), IWMS_VERSION, true);
        wp_enqueue_script('iwms-jspdf', 'https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js', array(), IWMS_VERSION, true);
        wp_enqueue_script('iwms-bootstrap-js', 'https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js', array('jquery'), null, true);
        // Keep dashboard app independent from CDN chart/pdf availability.
        wp_enqueue_script('iwms-dashboard', IWMS_URL . 'assets/js/dashboard.js', array('jquery'), $js_ver, true);
        wp_localize_script('iwms-dashboard', 'iwms_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('iwms_nonce')
        ));
    }

    public function render_dashboard()
    {
        if (!is_user_logged_in()) {
            return '';
        }

        if (!IWMS_Roles::has_capability('iwms_access_dashboard')) {
            return '<div class="alert alert-danger">You do not have permission to access this dashboard.</div>';
        }

        ob_start();
        ?>
        <div class="iwms-dashboard container-fluid">
            <div class="iwms-topbar">
                <div>
                    <h1>InfoSystems HRMS</h1>
                    <p>Workforce Management Suite</p>
                </div>
                <div class="iwms-topbar-right">
                    <select id="iwms-theme-select" class="form-select form-select-sm iwms-theme-select" aria-label="Theme Selector">
                        <option value="corporate-blue">Corporate Blue</option>
                        <option value="emerald">Emerald</option>
                        <option value="slate">Slate</option>
                        <option value="sunset">Sunset</option>
                        <option value="graphite">Graphite</option>
                    </select>
                    <div class="iwms-topbar-date"><?php echo esc_html(current_time('l, d M Y')); ?></div>
                    <div class="iwms-topbar-badge">
                        <?php echo esc_html(wp_get_current_user()->display_name); ?>
                    </div>
                </div>
            </div>
            <div class="row g-3 iwms-app-shell">
                <!-- Sidebar -->
                <div class="col-12 col-lg-3 col-xl-2">
                    <div class="sidebar iwms-sidebar-wrap">
                    <div class="d-flex flex-column p-3">
                        <h5 class="mb-3">IWMS Dashboard</h5>
                        <ul class="nav nav-pills flex-column mb-auto">
                            <li class="nav-item">
                                <a href="#" class="nav-link active" data-section="overview"><i class="bi bi-grid-1x2-fill"></i><span>Overview</span></a>
                            </li>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="attendance"><i class="bi bi-calendar2-check-fill"></i><span>Attendance</span></a>
                            </li>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="timer"><i class="bi bi-stopwatch-fill"></i><span>Time Tracker</span></a>
                            </li>
                            <?php if (IWMS_Roles::has_capability('iwms_submit_timesheet') || IWMS_Roles::has_capability('iwms_approve_timesheet') || IWMS_Roles::has_capability('iwms_regularize_timesheet')): ?>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="timesheets"><i class="bi bi-journal-check"></i><span>Timesheets</span></a>
                            </li>
                            <?php endif; ?>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="projects"><i class="bi bi-kanban-fill"></i><span>Projects</span></a>
                            </li>
                            <?php if (IWMS_Roles::has_capability('iwms_view_people')): ?>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="people"><i class="bi bi-people-fill"></i><span>People</span></a>
                            </li>
                            <?php endif; ?>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="leaves"><i class="bi bi-airplane-fill"></i><span>Leave Requests</span></a>
                            </li>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="requests"><i class="bi bi-inboxes-fill"></i><span>Request Center</span></a>
                            </li>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="announcements"><i class="bi bi-megaphone-fill"></i><span>Announcements</span></a>
                            </li>
                            <?php if (IWMS_Roles::has_capability('iwms_view_holidays')): ?>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="holidays"><i class="bi bi-stars"></i><span>Holidays</span></a>
                            </li>
                            <?php endif; ?>
                            <?php if (IWMS_Roles::has_capability('iwms_view_reports')): ?>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="resources"><i class="bi bi-people-fill"></i><span>Resources</span></a>
                            </li>
                            <?php endif; ?>
                            <?php if (IWMS_Roles::has_capability('iwms_view_reports')): ?>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="reports"><i class="bi bi-bar-chart-fill"></i><span>Reports</span></a>
                            </li>
                            <?php endif; ?>
                            <?php if (IWMS_Roles::has_capability('iwms_manage_payroll')): ?>
                            <li class="nav-item">
                                <a href="#" class="nav-link" data-section="payroll"><i class="bi bi-cash-stack"></i><span>Payroll</span></a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    </div>
                </div>

                <!-- Main Content -->
                <div class="col-12 col-lg-9 col-xl-10 iwms-main-wrap">
                    <div id="dashboard-content" class="iwms-section-enter">
                        <?php echo $this->render_overview(); ?>
                    </div>
                </div>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            function loadSection(section) {
                $('#dashboard-content').html('<div class="text-center"><div class="spinner-border" role="status"><span class="visually-hidden">Loading...</span></div></div>');
                $.ajax({
                    url: iwms_ajax.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'iwms_load_section',
                        section: section,
                        nonce: iwms_ajax.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#dashboard-content').removeClass('iwms-section-enter').addClass('iwms-section-exit');
                            setTimeout(function() {
                                $('#dashboard-content').html(response.data).removeClass('iwms-section-exit').addClass('iwms-section-enter');
                            }, 120);
                            $(document).trigger('iwms:section-loaded', [section]);
                        } else {
                            $('#dashboard-content').html('<div class="alert alert-danger">Error loading section.</div>');
                        }
                    },
                    error: function() {
                        $('#dashboard-content').html('<div class="alert alert-danger">Error loading section.</div>');
                    }
                });
            }

            $(document).on('click', '.iwms-dashboard [data-section]', function(e) {
                e.preventDefault();
                var section = $(this).data('section');
                if (!section) return;

                if ($(this).hasClass('nav-link') && $(this).closest('.sidebar').length) {
                    $('.sidebar .nav-link').removeClass('active');
                    $(this).addClass('active');
                }

                if ($(this).hasClass('nav-link') && $(this).closest('.iwms-inner-tabs').length) {
                    $(this).closest('.iwms-inner-tabs').find('.nav-link').removeClass('active');
                    $(this).addClass('active');
                    var sidebarMatch = $('.sidebar .nav-link[data-section=\"' + section + '\"]');
                    if (sidebarMatch.length) {
                        $('.sidebar .nav-link').removeClass('active');
                        sidebarMatch.addClass('active');
                    }
                }

                loadSection(section);
            });
        });
        </script>
        <?php
        return ob_get_clean();
    }

    public function load_section()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'iwms_nonce') || !IWMS_Roles::has_capability('iwms_access_dashboard')) {
            wp_die('Unauthorized');
        }

        $section = sanitize_text_field($_POST['section']);

        switch($section) {
            case 'overview':
                $content = $this->render_overview();
                break;
            case 'feeds':
                $content = $this->render_feeds();
                break;
            case 'profile':
                $content = $this->render_profile();
                break;
            case 'approvals':
                $content = $this->render_approvals();
                break;
            case 'attendance':
                $content = $this->render_attendance();
                break;
            case 'timer':
                $content = $this->render_timer();
                break;
            case 'timesheets':
                $content = $this->render_timesheets();
                break;
            case 'projects':
                $content = $this->render_projects();
                break;
            case 'people':
                if (!IWMS_Roles::has_capability('iwms_view_people')) {
                    $content = '<div class="alert alert-danger">You do not have permission to view people directory.</div>';
                } else {
                    $content = $this->render_people();
                }
                break;
            case 'leaves':
                $content = $this->render_leaves();
                break;
            case 'requests':
                $content = $this->render_requests();
                break;
            case 'announcements':
                $content = $this->render_announcements();
                break;
            case 'holidays':
                if (!IWMS_Roles::has_capability('iwms_view_holidays')) {
                    $content = '<div class="alert alert-danger">You do not have permission to view holidays.</div>';
                } else {
                    $content = $this->render_holidays();
                }
                break;
            case 'resources':
                if (!IWMS_Roles::has_capability('iwms_view_reports')) {
                    $content = '<div class="alert alert-danger">You do not have permission to view resource analytics.</div>';
                } else {
                    $content = $this->render_resources();
                }
                break;
            case 'reports':
                if (!IWMS_Roles::has_capability('iwms_view_reports')) {
                    $content = '<div class="alert alert-danger">You do not have permission to view reports.</div>';
                } else {
                    $content = $this->render_reports();
                }
                break;
            case 'payroll':
                if (!IWMS_Roles::has_capability('iwms_manage_payroll')) {
                    $content = '<div class="alert alert-danger">You do not have permission to manage payroll.</div>';
                } else {
                    $content = $this->render_payroll();
                }
                break;
            default:
                $content = '<div class="alert alert-warning">Section not found.</div>';
        }

        wp_send_json_success($content);
    }

    private function render_overview()
    {
        $user_id = get_current_user_id();
        $today = current_time('Y-m-d');

        // Get today's attendance
        $attendance_today = IWMS_Attendance::get_today_status($user_id);

        // Get this month's hours
        global $wpdb;
        $timelogs_table = $wpdb->prefix . 'iwms_timelogs';
        $month_hours = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(total_seconds)/3600 FROM $timelogs_table WHERE user_id = %d AND MONTH(date) = %d AND YEAR(date) = %d",
            $user_id, date('m'), date('Y')
        )) ?: 0;
        $today_hours = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(total_seconds)/3600 FROM $timelogs_table WHERE user_id = %d AND date = %s",
            $user_id, $today
        )) ?: 0;
        $week_hours = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(total_seconds)/3600 FROM $timelogs_table WHERE user_id = %d AND YEARWEEK(date, 1) = YEARWEEK(%s, 1)",
            $user_id, $today
        )) ?: 0;
        $month_billable = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(total_seconds)/3600 FROM $timelogs_table WHERE user_id = %d AND billable = 1 AND MONTH(date) = %d AND YEAR(date) = %d",
            $user_id, date('m'), date('Y')
        )) ?: 0;

        // Get pending leaves
        $leaves_table = $wpdb->prefix . 'iwms_leaves';
        $pending_leaves = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $leaves_table WHERE user_id = %d AND status = 'pending'",
            $user_id
        )) ?: 0;

        ob_start();
        ?>
        <h2>Employee Workspace</h2>
        <div class="card mb-3 iwms-hero-card">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="iwms-avatar-circle"><?php echo esc_html(strtoupper(substr(wp_get_current_user()->display_name, 0, 1))); ?></div>
                    <div>
                        <h5 class="mb-1">Good <?php echo esc_html((date('H') < 12 ? 'Morning' : (date('H') < 17 ? 'Afternoon' : 'Evening'))); ?>, <?php echo esc_html(wp_get_current_user()->display_name); ?></h5>
                        <p class="text-muted mb-0">Track attendance, time logs, approvals and payroll updates from one place.</p>
                    </div>
                </div>
                <div class="iwms-hero-pill">
                    <i class="bi bi-sun-fill"></i> <?php echo esc_html(current_time('l, d M Y')); ?>
                </div>
            </div>
        </div>

        <ul class="nav nav-tabs iwms-inner-tabs mb-3">
            <li class="nav-item"><a class="nav-link active" href="#" data-section="overview">Activities</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="feeds">Feeds</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="profile">Profile</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="approvals">Approvals</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="leaves">Leave</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="attendance">Attendance</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="timer">Time Logs</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="timesheets">Timesheets</a></li>
        </ul>

        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card iwms-productivity-widget">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6>Today Productivity</h6>
                                <h3><?php echo number_format($today_hours, 1); ?>h</h3>
                            </div>
                            <i class="bi bi-lightning-charge-fill"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card iwms-productivity-widget">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6>This Week</h6>
                                <h3><?php echo number_format($week_hours, 1); ?>h</h3>
                            </div>
                            <i class="bi bi-calendar-week-fill"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card iwms-productivity-widget">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6>This Month Billable</h6>
                                <h3><?php echo number_format($month_billable, 1); ?>h</h3>
                            </div>
                            <i class="bi bi-graph-up-arrow"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Recent Activities</span>
                <small class="text-muted">Auto-updated from logs and approvals</small>
            </div>
            <div class="card-body" id="iwms-overview-activity-list">
                <div class="iwms-skeleton mb-2" style="height: 18px; width: 90%;"></div>
                <div class="iwms-skeleton mb-2" style="height: 18px; width: 86%;"></div>
                <div class="iwms-skeleton" style="height: 18px; width: 72%;"></div>
            </div>
        </div>
        <div class="row mb-4">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Logged Hours Trend</span>
                        <div class="iwms-chart-actions">
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-overview-trend-chart" data-format="png">PNG</button>
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-overview-trend-chart" data-format="pdf">PDF</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-2">
                            <div class="col-md-4"><input type="date" class="form-control form-control-sm" id="iwms-overview-from"></div>
                            <div class="col-md-4"><input type="date" class="form-control form-control-sm" id="iwms-overview-to"></div>
                            <div class="col-md-4"><button class="btn btn-sm btn-primary w-100" id="iwms-overview-range-apply">Apply Range</button></div>
                        </div>
                        <canvas id="iwms-overview-trend-chart" height="120"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Billable Mix</span>
                        <div class="iwms-chart-actions">
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-overview-billable-chart" data-format="png">PNG</button>
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-overview-billable-chart" data-format="pdf">PDF</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <canvas id="iwms-overview-billable-chart" height="180"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div id="iwms-overview-drilldown" class="card mb-4">
            <div class="card-body">Click a chart element to view filtered records.</div>
        </div>
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card iwms-stat-card iwms-stat-card--blue">
                    <div class="card-body">
                        <div class="iwms-card-icon"><i class="bi bi-person-check-fill"></i></div>
                        <h5 class="card-title">Today's Status</h5>
                        <p class="card-text">
                            <?php echo $attendance_today ? 'Checked In: ' . date('H:i', strtotime($attendance_today->check_in)) : 'Not Checked In'; ?>
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card iwms-stat-card iwms-stat-card--green">
                    <div class="card-body">
                        <div class="iwms-card-icon"><i class="bi bi-clock-history"></i></div>
                        <h5 class="card-title">Monthly Hours</h5>
                        <p class="card-text"><?php echo number_format($month_hours, 1); ?> hrs</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card iwms-stat-card iwms-stat-card--amber">
                    <div class="card-body">
                        <div class="iwms-card-icon"><i class="bi bi-envelope-paper-fill"></i></div>
                        <h5 class="card-title">Pending Leaves</h5>
                        <p class="card-text"><?php echo $pending_leaves; ?></p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card iwms-stat-card iwms-stat-card--cyan">
                    <div class="card-body">
                        <div class="iwms-card-icon"><i class="bi bi-kanban-fill"></i></div>
                        <h5 class="card-title">Active Projects</h5>
                        <p class="card-text"><?php echo $this->get_active_projects_count($user_id); ?></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <h4>Recent Time Logs</h4>
                <?php echo $this->render_recent_logs(); ?>
            </div>
            <div class="col-md-6">
                <h4>Upcoming Tasks</h4>
                <p>No upcoming tasks.</p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_attendance()
    {
        ob_start();
        ?>
        <h2>Attendance Summary</h2>
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="card-title mb-0">Today's Attendance</h5>
                    <div class="d-flex gap-2">
                        <button id="check-in-btn" class="btn btn-success">Check In</button>
                        <button id="check-out-btn" class="btn btn-danger">Check Out</button>
                    </div>
                </div>
                <p id="attendance-status" class="mt-2 mb-0"></p>
            </div>
        </div>

        <div class="row g-3 mb-3" id="attendance-summary-cards">
            <div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Present Days</h6><h3 id="attendance-present-days">0</h3></div></div></div>
            <div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Absent Days</h6><h3 id="attendance-absent-days">0</h3></div></div></div>
            <div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Leave Days</h6><h3 id="attendance-leave-days">0</h3></div></div></div>
            <div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Hours Worked</h6><h3 id="attendance-worked-hours">0.0</h3></div></div></div>
        </div>

        <div class="card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>Weekly Attendance Timeline</span>
                <div class="d-flex gap-2 align-items-center">
                    <input type="date" id="attendance-week-start" class="form-control form-control-sm">
                    <input type="date" id="attendance-week-end" class="form-control form-control-sm">
                </div>
            </div>
            <div class="card-body p-0">
                <div id="attendance-week-grid" class="iwms-week-grid"></div>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">Monthly Attendance Logs</div>
            <div class="card-body">
                <table class="table table-striped" id="attendance-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th>Total Hours</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_feeds()
    {
        ob_start();
        ?>
        <h2>Activity Feeds</h2>
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Organization Announcements</span>
                <a href="#" class="btn btn-sm btn-outline-primary" data-section="announcements">Open Announcements</a>
            </div>
            <div class="card-body" id="announcements-wrap"><?php echo $this->render_announcements_server_html(); ?></div>
        </div>
        <div class="card">
            <div class="card-header">Recent Work Activity</div>
            <div class="card-body" id="iwms-overview-activity-list">Loading activity feed...</div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_profile()
    {
        $user = wp_get_current_user();
        $department = get_user_meta($user->ID, 'iwms_department', true);
        $designation = get_user_meta($user->ID, 'iwms_job_title', true);
        $manager_id = intval(get_user_meta($user->ID, 'iwms_manager_id', true));
        $manager = $manager_id ? get_userdata($manager_id) : null;
        $manager_name = ($manager && isset($manager->display_name)) ? $manager->display_name : '-';
        $salary = (float) get_user_meta($user->ID, 'iwms_monthly_salary', true);
        if ($salary <= 0) {
            $salary = (float) get_user_meta($user->ID, 'iwms_base_salary', true);
        }

        ob_start();
        ?>
        <h2>My Profile</h2>
        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4"><strong>Name:</strong> <?php echo esc_html($user->display_name); ?></div>
                    <div class="col-md-4"><strong>Email:</strong> <?php echo esc_html($user->user_email); ?></div>
                    <div class="col-md-4"><strong>Role:</strong> <?php echo esc_html(IWMS_Roles::get_user_role($user->ID)); ?></div>
                    <div class="col-md-4"><strong>Department:</strong> <?php echo esc_html($department ?: '-'); ?></div>
                    <div class="col-md-4"><strong>Designation:</strong> <?php echo esc_html($designation ?: '-'); ?></div>
                    <div class="col-md-4"><strong>Reporting Manager:</strong> <?php echo esc_html($manager_name); ?></div>
                    <div class="col-md-4"><strong>Monthly Salary:</strong> <?php echo esc_html(number_format($salary, 2)); ?></div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_approvals()
    {
        $can_leave_approve = IWMS_Roles::has_capability('iwms_approve_leave');
        $can_timesheet_approve = IWMS_Roles::has_capability('iwms_approve_timesheet');
        ob_start();
        ?>
        <h2>Approvals</h2>
        <?php if (!$can_leave_approve && !$can_timesheet_approve): ?>
        <div class="alert alert-info">No approval queues are assigned for your role.</div>
        <?php endif; ?>
        <?php if ($can_leave_approve): ?>
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Pending Leave Approvals</span>
                <a href="#" class="btn btn-sm btn-outline-primary" data-section="leaves">Open Leaves</a>
            </div>
            <div class="card-body" id="pending-leaves-list"><?php echo $this->render_pending_leaves_server_html(); ?></div>
        </div>
        <?php endif; ?>
        <?php if ($can_timesheet_approve): ?>
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Pending Timesheet Approvals</span>
                <a href="#" class="btn btn-sm btn-outline-primary" data-section="timesheets">Open Timesheets</a>
            </div>
            <div class="card-body" id="pending-timesheets-wrap"><?php echo $this->render_pending_timesheets_server_html(); ?></div>
        </div>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }

    private function render_timer()
    {
        ob_start();
        ?>
        <h2>Time Logs</h2>
        <ul class="nav nav-tabs iwms-inner-tabs mb-3">
            <li class="nav-item"><a class="nav-link active" href="#" data-section="timer">Time Logs</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="timesheets">Timesheets</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="requests">Jobs</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="projects">Projects</a></li>
        </ul>
        <div class="card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <h5 class="card-title mb-0">Quick Log + Live Timer</h5>
                    <div class="iwms-timer-chip" id="timer-display">00:00:00</div>
                </div>
                <div class="row mb-3 g-2">
                    <div class="col-md-3">
                        <select id="project-select" class="form-select">
                            <option value="">Select Project (Optional)</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="date" id="manual-date" class="form-control" required>
                    </div>
                    <div class="col-md-2">
                        <input type="time" id="manual-start" class="form-control" required>
                    </div>
                    <div class="col-md-2">
                        <input type="time" id="manual-end" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <input type="text" id="task-name" class="form-control" placeholder="Task Name">
                    </div>
                </div>
                <div class="row mb-3 g-2">
                    <div class="col-md-4">
                        <textarea id="task-description" class="form-control" placeholder="Description (Optional)"></textarea>
                    </div>
                    <div class="col-md-2">
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="billable-check">
                            <label class="form-check-label" for="billable-check">Billable</label>
                        </div>
                    </div>
                    <div class="col-md-6 d-flex flex-wrap gap-2">
                        <button id="start-timer-btn" class="btn btn-primary">Start Timer</button>
                        <button id="manual-log-btn" class="btn btn-outline-primary">Log Time</button>
                        <button id="pause-timer-btn" class="btn btn-warning" style="display:none;">Pause</button>
                        <button id="resume-timer-btn" class="btn btn-secondary" style="display:none;">Resume</button>
                        <button id="stop-timer-btn" class="btn btn-danger" style="display:none;">Stop Timer</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mt-3 d-none">
            <div class="card-header">Manual Time Entry (Legacy Form)</div>
            <div class="card-body">
                <form id="manual-time-form">
                    <div class="row">
                        <div class="col-md-3">
                            <input type="date" id="manual-date-legacy" class="form-control" required>
                        </div>
                        <div class="col-md-2">
                            <input type="time" id="manual-start-legacy" class="form-control" required>
                        </div>
                        <div class="col-md-2">
                            <input type="time" id="manual-end-legacy" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <input type="text" id="manual-task-legacy" class="form-control" placeholder="Task Name" required>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-success">Log Time</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Today's Time Logs</span>
                <strong id="timelog-day-total">0.00 Hrs</strong>
            </div>
            <div class="card-body">
                <table class="table table-striped" id="timelogs-table">
                    <thead>
                        <tr>
                            <th>Task</th>
                            <th>Project</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Duration</th>
                            <th>Billable</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_timesheets()
    {
        $can_submit = IWMS_Roles::has_capability('iwms_submit_timesheet');
        $can_approve = IWMS_Roles::has_capability('iwms_approve_timesheet');
        $can_regularize = IWMS_Roles::has_capability('iwms_regularize_timesheet');

        ob_start();
        ?>
        <h2>Timesheet Management</h2>

        <?php if ($can_submit): ?>
        <div class="card mb-3">
            <div class="card-header"><h5>Submit Timesheet</h5></div>
            <div class="card-body">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label for="timesheet-start" class="form-label">Period Start</label>
                        <input type="date" id="timesheet-start" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label for="timesheet-end" class="form-label">Period End</label>
                        <input type="date" id="timesheet-end" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <button id="submit-timesheet-btn" class="btn btn-primary w-100">Submit For Approval</button>
                    </div>
                </div>
                <small class="text-muted d-block mt-2">Expected hours are calculated as 9 x working days, excluding approved leave and holidays.</small>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5>My Timesheets</h5></div>
            <div class="card-body" id="my-timesheets-wrap"><?php echo $this->render_my_timesheets_server_html(); ?></div>
        </div>
        <div class="card mb-3">
            <div class="card-header"><h5>Timesheet Verification & Adjustment Detail</h5></div>
            <div class="card-body" id="timesheet-detail-wrap">
                Select a submitted timesheet and click <strong>View</strong> to open verification details.
            </div>
        </div>
        <?php endif; ?>

        <?php if ($can_approve): ?>
        <div class="card mb-3">
            <div class="card-header"><h5>PM Approval Queue</h5></div>
            <div class="card-body" id="pending-timesheets-wrap"><?php echo $this->render_pending_timesheets_server_html(); ?></div>
        </div>
        <?php endif; ?>

        <?php if ($can_regularize): ?>
        <div class="card">
            <div class="card-header"><h5>HR Regularization Queue</h5></div>
            <div class="card-body" id="regularization-timesheets-wrap"><?php echo $this->render_regularization_server_html(); ?></div>
        </div>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }

    private function render_projects()
    {
        $user_id = get_current_user_id();
        $role = IWMS_Roles::get_user_role($user_id);
        $can_manage = IWMS_Roles::has_capability('iwms_manage_projects');

        ob_start();
        ?>
        <h2>Project Management</h2>

        <?php if ($can_manage): ?>
        <div class="card mb-3">
            <div class="card-header">
                <h5>Create New Project</h5>
            </div>
            <div class="card-body">
                <form id="create-project-form">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="project-name" class="form-label">Project Name *</label>
                                <input type="text" class="form-control" id="project-name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="project-manager" class="form-label">Project Manager *</label>
                                <select class="form-select" id="project-manager" required>
                                    <option value="">Select Manager</option>
                                    <?php
                                    $managers = get_users(array('role' => 'iwms_project_manager'));
                                    foreach ($managers as $manager) {
                                        echo '<option value="' . $manager->ID . '">' . $manager->display_name . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="project-budget" class="form-label">Budget</label>
                                <input type="number" class="form-control" id="project-budget" step="0.01">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="project-hours" class="form-label">Estimated Hours</label>
                                <input type="number" class="form-control" id="project-hours" step="0.01">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="project-start" class="form-label">Start Date</label>
                                <input type="date" class="form-control" id="project-start">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="project-end" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="project-end">
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="project-description" class="form-label">Description</label>
                        <textarea class="form-control" id="project-description" rows="3"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Create Project</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h5>My Projects</h5>
            </div>
            <div class="card-body">
                <div id="projects-list">
                    <?php echo $this->render_projects_server_html(); ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_people()
    {
        $can_manage = IWMS_Roles::has_capability('iwms_manage_people');
        ob_start();
        ?>
        <h2>People Directory</h2>
        <?php if ($can_manage): ?>
        <div class="card mb-3">
            <div class="card-header"><h5>Add Employee</h5></div>
            <div class="card-body">
                <form id="create-employee-form">
                    <div class="row g-2">
                        <div class="col-md-2"><input type="text" id="emp-first-name" class="form-control" placeholder="First Name" required></div>
                        <div class="col-md-2"><input type="text" id="emp-last-name" class="form-control" placeholder="Last Name"></div>
                        <div class="col-md-3"><input type="email" id="emp-email" class="form-control" placeholder="Email" required></div>
                        <div class="col-md-2">
                            <select id="emp-role" class="form-select">
                                <option value="iwms_employee">Employee</option>
                                <option value="iwms_team_lead">Team Lead</option>
                                <option value="iwms_project_manager">Project Manager</option>
                                <option value="iwms_hr_manager">HR Manager</option>
                                <option value="iwms_finance_manager">Finance Manager</option>
                            </select>
                        </div>
                        <div class="col-md-3"><input type="text" id="emp-department" class="form-control" placeholder="Department"></div>
                    </div>
                    <div class="row g-2 mt-1">
                        <div class="col-md-3"><input type="text" id="emp-designation" class="form-control" placeholder="Designation"></div>
                        <div class="col-md-3"><input type="number" step="0.01" min="0" id="emp-salary" class="form-control" placeholder="Monthly Salary"></div>
                        <div class="col-md-3"><input type="number" id="emp-manager-id" class="form-control" placeholder="Manager User ID (optional)"></div>
                        <div class="col-md-3"><button type="submit" class="btn btn-primary w-100">Create Employee</button></div>
                    </div>
                </form>
                <div id="create-employee-result" class="small mt-2 text-muted"></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><h5>Organization Directory</h5></div>
            <div class="card-body" id="people-directory-wrap"><?php echo $this->render_people_server_html(); ?></div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_announcements()
    {
        $can_manage = IWMS_Roles::has_capability('iwms_manage_announcements');
        ob_start();
        ?>
        <h2>Announcements</h2>
        <?php if ($can_manage): ?>
        <div class="card mb-3">
            <div class="card-header"><h5>Publish Announcement</h5></div>
            <div class="card-body">
                <form id="announcement-form">
                    <div class="row g-2">
                        <div class="col-md-4"><input type="text" id="announcement-title" class="form-control" placeholder="Title" required></div>
                        <div class="col-md-3">
                            <select id="announcement-audience" class="form-select">
                                <option value="all">All Employees</option>
                                <option value="managers">Managers</option>
                                <option value="hr">HR Team</option>
                            </select>
                        </div>
                        <div class="col-md-5"><textarea id="announcement-message" class="form-control" rows="2" placeholder="Announcement message..." required></textarea></div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-2">Publish</button>
                </form>
            </div>
        </div>
        <?php endif; ?>
        <div class="card">
            <div class="card-header"><h5>Latest Announcements</h5></div>
            <div class="card-body" id="announcements-wrap"><?php echo $this->render_announcements_server_html(); ?></div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_requests()
    {
        $can_manage = IWMS_Roles::has_capability('iwms_manage_people');
        ob_start();
        ?>
        <h2>Request Center</h2>
        <div class="card mb-3">
            <div class="card-header"><h5>Submit Request</h5></div>
            <div class="card-body">
                <form id="request-form">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <select id="request-type" class="form-select">
                                <option value="general">General</option>
                                <option value="attendance_regularization">Attendance Regularization</option>
                                <option value="leave_correction">Leave Correction</option>
                                <option value="timesheet_correction">Timesheet Correction</option>
                                <option value="payroll_query">Payroll Query</option>
                            </select>
                        </div>
                        <div class="col-md-4"><input type="text" id="request-subject" class="form-control" placeholder="Subject" required></div>
                        <div class="col-md-5"><textarea id="request-details" class="form-control" rows="2" placeholder="Details"></textarea></div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-2">Submit Request</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5><?php echo $can_manage ? 'All Requests' : 'My Requests'; ?></h5></div>
            <div class="card-body" id="requests-wrap"><?php echo $this->render_requests_server_html($can_manage); ?></div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_leaves()
    {
        $user_id = get_current_user_id();
        $role = IWMS_Roles::get_user_role($user_id);
        $can_approve = IWMS_Roles::has_capability('iwms_approve_leave');

        ob_start();
        ?>
        <h2>Leave Summary</h2>
        <ul class="nav nav-tabs iwms-inner-tabs mb-3">
            <li class="nav-item"><a class="nav-link active" href="#" data-section="leaves">Leave Summary</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="leaves">Leave Balance</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-section="leaves">Time Off Requests</a></li>
        </ul>

        <?php $leave_counts = $this->get_leave_counts($user_id); ?>
        <div class="row g-3 mb-3" id="leave-summary-cards">
            <div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Paid Leave</h6><h3 id="leave-paid-booked"><?php echo esc_html($leave_counts['paid']); ?></h3><small>Booked</small></div></div></div>
            <div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Sick Leave</h6><h3 id="leave-sick-booked"><?php echo esc_html($leave_counts['sick']); ?></h3><small>Booked</small></div></div></div>
            <div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Casual Leave</h6><h3 id="leave-casual-booked"><?php echo esc_html($leave_counts['casual']); ?></h3><small>Booked</small></div></div></div>
            <div class="col-md-3"><div class="card iwms-kpi-card"><div class="card-body"><h6>Unpaid Leave</h6><h3 id="leave-unpaid-booked"><?php echo esc_html($leave_counts['unpaid']); ?></h3><small>Booked</small></div></div></div>
        </div>

        <?php if ($can_approve): ?>
        <div class="card mb-3">
            <div class="card-header">
                <h5>Pending Leave Requests</h5>
            </div>
            <div class="card-body">
                <div id="pending-leaves-list">
                    <?php echo $this->render_pending_leaves_server_html(); ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-header">Upcoming Time Off & Holidays</div>
            <div class="card-body" id="leave-upcoming-list"><?php echo $this->render_leave_items_server_html($user_id, true); ?></div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Past Time Off & Holidays</div>
            <div class="card-body" id="leave-past-list"><?php echo $this->render_leave_items_server_html($user_id, false); ?></div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5>Request Leave</h5>
                    </div>
                    <div class="card-body">
                        <form id="leave-request-form">
                            <div class="mb-3">
                                <label for="leave-type" class="form-label">Leave Type</label>
                                <select class="form-select" id="leave-type" required>
                                    <option value="">Select Type</option>
                                    <option value="paid">Paid Leave</option>
                                    <option value="sick">Sick Leave</option>
                                    <option value="casual">Casual Leave</option>
                                    <option value="unpaid">Unpaid Leave</option>
                                </select>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="start-date" class="form-label">Start Date</label>
                                        <input type="date" class="form-control" id="start-date" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="end-date" class="form-label">End Date</label>
                                        <input type="date" class="form-control" id="end-date" required>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="leave-reason" class="form-label">Reason</label>
                                <textarea class="form-control" id="leave-reason" rows="3" required></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Submit Request</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h5>My Leave History</h5>
                    </div>
                    <div class="card-body">
                        <div id="my-leaves-list">
                            <?php echo $this->render_my_leaves_server_html($user_id); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_reports()
    {
        ob_start();
        ?>
        <h2>Reports</h2>
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <input type="date" class="form-control" id="report-date" value="<?php echo esc_attr(current_time('Y-m-d')); ?>">
            </div>
            <div class="col-md-2">
                <select id="report-month" class="form-select">
                    <?php for ($i = 1; $i <= 12; $i++): ?>
                        <option value="<?php echo esc_attr($i); ?>" <?php selected($i, intval(current_time('m'))); ?>><?php echo esc_html(date('F', mktime(0, 0, 0, $i, 10))); ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="number" id="report-year" class="form-control" value="<?php echo esc_attr(current_time('Y')); ?>">
            </div>
            <div class="col-md-5 d-flex gap-2">
                <button class="btn btn-primary" id="load-daily-report-btn">Daily</button>
                <button class="btn btn-outline-primary" id="load-monthly-report-btn">Monthly</button>
                <button class="btn btn-outline-primary" id="load-project-report-btn">Projects</button>
                <button class="btn btn-outline-primary" id="load-payroll-report-btn">Payroll</button>
            </div>
        </div>
        <div id="reports-output" class="card">
            <div class="card-body">Select a report to load analytics.</div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_holidays()
    {
        $can_manage = IWMS_Roles::has_capability('iwms_manage_holidays');
        ob_start();
        ?>
        <h2>Holiday Calendar</h2>
        <?php if ($can_manage): ?>
        <div class="card mb-3">
            <div class="card-body">
                <h5 class="card-title">Add Holiday</h5>
                <form id="add-holiday-form" class="row g-2">
                    <div class="col-md-3">
                        <input type="date" class="form-control" id="holiday-date" required>
                    </div>
                    <div class="col-md-5">
                        <input type="text" class="form-control" id="holiday-name" placeholder="Holiday name" required>
                    </div>
                    <div class="col-md-2">
                        <select id="holiday-type" class="form-select">
                            <option value="holiday">Holiday</option>
                            <option value="festival">Festival</option>
                            <option value="company">Company Offsite</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100" type="submit">Save</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Yearly Holidays</span>
                <input type="number" id="holiday-year" class="form-control form-control-sm" style="width: 120px;" value="<?php echo esc_attr(current_time('Y')); ?>">
            </div>
            <div class="card-body" id="holidays-list">Loading holidays...</div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_resources()
    {
        ob_start();
        ?>
        <h2>Resource Availability</h2>
        <div class="row mb-3">
            <div class="col-md-2">
                <select id="resource-month" class="form-select">
                    <?php for ($i = 1; $i <= 12; $i++): ?>
                        <option value="<?php echo esc_attr($i); ?>" <?php selected($i, intval(current_time('m'))); ?>><?php echo esc_html(date('F', mktime(0, 0, 0, $i, 10))); ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="number" id="resource-year" class="form-control" value="<?php echo esc_attr(current_time('Y')); ?>">
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary" id="load-resource-btn">Load</button>
            </div>
        </div>
        <div id="resource-summary" class="row g-3 mb-3"></div>
        <div class="row g-3 mb-3">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Capacity Distribution</span>
                        <div class="iwms-chart-actions">
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-resource-distribution-chart" data-format="png">PNG</button>
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-resource-distribution-chart" data-format="pdf">PDF</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <canvas id="iwms-resource-distribution-chart" height="180"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Employee Utilization %</span>
                        <div class="iwms-chart-actions">
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-resource-utilization-chart" data-format="png">PNG</button>
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-resource-utilization-chart" data-format="pdf">PDF</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-2">
                            <div class="col-md-4"><input type="date" class="form-control form-control-sm" id="iwms-resource-from"></div>
                            <div class="col-md-4"><input type="date" class="form-control form-control-sm" id="iwms-resource-to"></div>
                            <div class="col-md-4"><button class="btn btn-sm btn-primary w-100" id="iwms-resource-range-apply">Apply Range</button></div>
                        </div>
                        <canvas id="iwms-resource-utilization-chart" height="180"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div id="iwms-resource-drilldown" class="card mb-3">
            <div class="card-body">Click utilization bars to open employee-level details.</div>
        </div>
        <div id="resource-table-wrap" class="card">
            <div class="card-body">Load resource data to view utilization.</div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_payroll()
    {
        ob_start();
        ?>
        <h2>Payroll Management</h2>
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label">Month</label>
                        <select id="payroll-month" class="form-select">
                            <?php for ($i = 1; $i <= 12; $i++): ?>
                                <option value="<?php echo esc_attr($i); ?>" <?php selected($i, intval(current_time('m'))); ?>><?php echo esc_html(date('F', mktime(0, 0, 0, $i, 10))); ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Year</label>
                        <input type="number" id="payroll-year" class="form-control" value="<?php echo esc_attr(current_time('Y')); ?>">
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button id="generate-payroll-btn" class="btn btn-primary">Generate Payroll</button>
                        <button id="load-payroll-btn" class="btn btn-outline-primary">Refresh</button>
                    </div>
                </div>
            </div>
        </div>
        <div id="payroll-output" class="card">
            <div class="card-body">Load payroll to view results.</div>
        </div>
        <div class="row g-3 mt-1">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Payroll Trend</span>
                        <div class="iwms-chart-actions">
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-payroll-trend-chart" data-format="png">PNG</button>
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-payroll-trend-chart" data-format="pdf">PDF</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-2">
                            <div class="col-md-4"><input type="date" class="form-control form-control-sm" id="iwms-payroll-from"></div>
                            <div class="col-md-4"><input type="date" class="form-control form-control-sm" id="iwms-payroll-to"></div>
                            <div class="col-md-4"><button class="btn btn-sm btn-primary w-100" id="iwms-payroll-range-apply">Apply Range</button></div>
                        </div>
                        <canvas id="iwms-payroll-trend-chart" height="180"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Top Salary Allocation</span>
                        <div class="iwms-chart-actions">
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-payroll-top-chart" data-format="png">PNG</button>
                            <button class="btn btn-sm btn-outline-secondary iwms-export-chart" data-chart-id="iwms-payroll-top-chart" data-format="pdf">PDF</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <canvas id="iwms-payroll-top-chart" height="180"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div id="iwms-payroll-drilldown" class="card mt-3">
            <div class="card-body">Click salary bars/slices to open filtered payroll details.</div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function get_active_projects_count($user_id)
    {
        global $wpdb;
        $assignment_table = $wpdb->prefix . 'iwms_project_assignments';
        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $assignment_table WHERE user_id = %d",
            $user_id
        )) ?: 0;
    }

    private function render_recent_logs()
    {
        $user_id = get_current_user_id();
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_timelogs';
        
        $logs = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE user_id = %d ORDER BY start_time DESC LIMIT 5",
            $user_id
        ));
        
        if (empty($logs)) {
            return '<p>No recent time logs.</p>';
        }
        
        $output = '<ul class="list-group">';
        foreach ($logs as $log) {
            $duration = gmdate('H:i:s', $log->total_seconds);
            $output .= '<li class="list-group-item">' . esc_html($log->task_name) . ' - ' . $duration . '</li>';
        }
        $output .= '</ul>';
        
        return $output;
    }

    private function get_leave_counts($user_id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_leaves';
        $types = array('paid', 'sick', 'casual', 'unpaid');
        $counts = array('paid' => 0, 'sick' => 0, 'casual' => 0, 'unpaid' => 0);
        foreach ($types as $type) {
            $counts[$type] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE user_id=%d AND leave_type=%s AND status='approved'",
                $user_id,
                $type
            ));
        }
        return $counts;
    }

    private function render_my_leaves_server_html($user_id)
    {
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_leaves';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, a.display_name as approver_name
             FROM $table l
             LEFT JOIN {$wpdb->users} a ON a.ID=l.approved_by
             WHERE l.user_id=%d
             ORDER BY l.id DESC LIMIT 20",
            $user_id
        ));
        if (empty($rows)) return '<p>No leave history found.</p>';
        $html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Type</th><th>From</th><th>To</th><th>Status</th><th>Approved By</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td>' . esc_html($r->leave_type) . '</td><td>' . esc_html($r->start_date) . '</td><td>' . esc_html($r->end_date) . '</td><td>' . esc_html($r->status) . '</td><td>' . esc_html($r->approver_name ?: '-') . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
        return $html;
    }

    private function render_pending_leaves_server_html()
    {
        if (!IWMS_Roles::has_capability('iwms_approve_leave')) return '<p>No approval access.</p>';
        global $wpdb;
        $table = $wpdb->prefix . 'iwms_leaves';
        $rows = $wpdb->get_results(
            "SELECT l.*, u.display_name FROM $table l LEFT JOIN {$wpdb->users} u ON u.ID=l.user_id WHERE l.status IN ('pending','manager_approved') ORDER BY l.id DESC LIMIT 20"
        );
        if (empty($rows)) return '<p>No pending leave requests.</p>';
        $html = '<div class="list-group">';
        foreach ($rows as $r) {
            $html .= '<div class="list-group-item"><h6>' . esc_html($r->display_name) . '</h6><p>' . esc_html($r->leave_type) . ' from ' . esc_html($r->start_date) . ' to ' . esc_html($r->end_date) . '</p></div>';
        }
        $html .= '</div>';
        return $html;
    }

    private function render_leave_items_server_html($user_id, $upcoming = true)
    {
        global $wpdb;
        $today = current_time('Y-m-d');
        $condition = $upcoming ? 'start_date >= %s' : 'end_date < %s';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT leave_type, start_date, end_date, status, reason
             FROM {$wpdb->prefix}iwms_leaves
             WHERE user_id=%d AND status IN ('approved','pending') AND {$condition}
             ORDER BY start_date " . ($upcoming ? "ASC" : "DESC") . " LIMIT 10",
            $user_id,
            $today
        ));
        if (empty($rows)) return $upcoming ? '<p>No upcoming time off.</p>' : '<p>No past records.</p>';
        $html = '<div class="list-group">';
        foreach ($rows as $r) {
            $html .= '<div class="list-group-item"><strong>' . esc_html($r->leave_type) . '</strong> • ' . esc_html($r->start_date) . ' to ' . esc_html($r->end_date) . '<br><small>' . esc_html($r->status) . '</small></div>';
        }
        $html .= '</div>';
        return $html;
    }

    private function render_projects_server_html()
    {
        global $wpdb;
        $uid = get_current_user_id();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.*, u.display_name as manager_name
             FROM {$wpdb->prefix}iwms_projects p
             LEFT JOIN {$wpdb->users} u ON u.ID=p.manager_id
             LEFT JOIN {$wpdb->prefix}iwms_project_assignments pa ON pa.project_id=p.id
             WHERE p.manager_id=%d OR pa.user_id=%d
             GROUP BY p.id ORDER BY p.created_at DESC LIMIT 20",
            $uid,
            $uid
        ));
        if (empty($rows)) return '<p>No projects found.</p>';
        $html = '<div class="row">';
        foreach ($rows as $p) {
            $html .= '<div class="col-md-6 mb-3"><div class="card"><div class="card-body"><h5>' . esc_html($p->name) . '</h5><p>' . esc_html($p->description ?: 'No description') . '</p><div><strong>Manager:</strong> ' . esc_html($p->manager_name ?: '-') . '</div></div></div></div>';
        }
        $html .= '</div>';
        return $html;
    }

    private function render_people_server_html()
    {
        $users = get_users(array('role__in' => array('iwms_hr_manager', 'iwms_project_manager', 'iwms_team_lead', 'iwms_employee', 'iwms_finance_manager'), 'orderby' => 'display_name', 'order' => 'ASC', 'number' => 200));
        if (empty($users)) return '<p>No employees found.</p>';
        $html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Department</th><th>Designation</th></tr></thead><tbody>';
        foreach ($users as $u) {
            $html .= '<tr><td>' . esc_html($u->display_name) . '</td><td>' . esc_html($u->user_email) . '</td><td>' . esc_html($u->roles[0] ?? '-') . '</td><td>' . esc_html(get_user_meta($u->ID, 'iwms_department', true) ?: '-') . '</td><td>' . esc_html(get_user_meta($u->ID, 'iwms_job_title', true) ?: '-') . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
        return $html;
    }

    private function render_announcements_server_html()
    {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT a.*, u.display_name FROM {$wpdb->prefix}iwms_announcements a LEFT JOIN {$wpdb->users} u ON u.ID=a.created_by ORDER BY a.created_at DESC LIMIT 20");
        if (empty($rows)) return '<p>No announcements yet.</p>';
        $html = '<div class="list-group">';
        foreach ($rows as $r) {
            $html .= '<div class="list-group-item"><h6>' . esc_html($r->title) . '</h6><p>' . esc_html($r->message) . '</p><small>' . esc_html($r->display_name ?: '-') . '</small></div>';
        }
        $html .= '</div>';
        return $html;
    }

    private function render_requests_server_html($can_manage)
    {
        global $wpdb;
        if ($can_manage) {
            $rows = $wpdb->get_results("SELECT r.*, u.display_name FROM {$wpdb->prefix}iwms_requests r LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id ORDER BY r.created_at DESC LIMIT 50");
        } else {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT r.*, u.display_name FROM {$wpdb->prefix}iwms_requests r LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id WHERE r.user_id=%d ORDER BY r.created_at DESC LIMIT 50", get_current_user_id()));
        }
        if (empty($rows)) return '<p>No requests found.</p>';
        $html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Employee</th><th>Type</th><th>Subject</th><th>Status</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td>' . esc_html($r->display_name ?: '-') . '</td><td>' . esc_html($r->request_type) . '</td><td>' . esc_html($r->subject) . '</td><td>' . esc_html($r->status) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
        return $html;
    }

    private function render_my_timesheets_server_html()
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}iwms_timesheets WHERE user_id=%d ORDER BY period_start DESC LIMIT 20", get_current_user_id()));
        if (empty($rows)) return '<p>No timesheets submitted yet.</p>';
        $html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Period</th><th>Submitted</th><th>Approved</th><th>Status</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td>' . esc_html($r->period_start) . ' to ' . esc_html($r->period_end) . '</td><td>' . esc_html(number_format((float) $r->submitted_hours, 2)) . 'h</td><td>' . esc_html(number_format((float) $r->final_hours, 2)) . 'h</td><td>' . esc_html($r->pm_status) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
        return $html;
    }

    private function render_pending_timesheets_server_html()
    {
        if (!IWMS_Roles::has_capability('iwms_approve_timesheet')) return '<p>No approval access.</p>';
        global $wpdb;
        $rows = $wpdb->get_results("SELECT t.*, u.display_name FROM {$wpdb->prefix}iwms_timesheets t LEFT JOIN {$wpdb->users} u ON u.ID=t.user_id WHERE t.pm_status='pending' ORDER BY t.period_start DESC LIMIT 30");
        if (empty($rows)) return '<p>No pending timesheets.</p>';
        $html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Employee</th><th>Period</th><th>Submitted</th><th>Expected</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr><td>' . esc_html($r->display_name ?: '-') . '</td><td>' . esc_html($r->period_start) . ' to ' . esc_html($r->period_end) . '</td><td>' . esc_html(number_format((float) $r->submitted_hours, 2)) . 'h</td><td>' . esc_html(number_format((float) $r->expected_hours, 2)) . 'h</td></tr>';
        }
        $html .= '</tbody></table></div>';
        return $html;
    }

    private function render_regularization_server_html()
    {
        if (!IWMS_Roles::has_capability('iwms_regularize_timesheet')) return '<p>No regularization access.</p>';
        global $wpdb;
        $rows = $wpdb->get_results("SELECT t.*, u.display_name FROM {$wpdb->prefix}iwms_timesheets t LEFT JOIN {$wpdb->users} u ON u.ID=t.user_id WHERE t.pm_status='approved' AND (t.submitted_hours + t.regularized_hours) < t.expected_hours ORDER BY t.period_start DESC LIMIT 30");
        if (empty($rows)) return '<p>No records requiring regularization.</p>';
        $html = '<div class="iwms-table-wrap"><table class="table table-striped"><thead><tr><th>Employee</th><th>Period</th><th>Shortfall</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $shortfall = max(0, ((float) $r->expected_hours - ((float) $r->submitted_hours + (float) $r->regularized_hours)));
            $html .= '<tr><td>' . esc_html($r->display_name ?: '-') . '</td><td>' . esc_html($r->period_start) . ' to ' . esc_html($r->period_end) . '</td><td>' . esc_html(number_format($shortfall, 2)) . 'h</td></tr>';
        }
        $html .= '</tbody></table></div>';
        return $html;
    }
}
