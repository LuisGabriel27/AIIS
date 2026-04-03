<?php

require_once __DIR__ . '/includes/auth_check.php';

$adminActivePage = 'calendar';
$adminPageTitle = 'Academic Year Calendar';
$errorMessage = null;
$successMessage = admin_get_flash('success');

if (admin_is_post()) {
    $action = trim($_POST['action'] ?? 'create_event');
    $eventId = (int) ($_POST['event_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $eventDate = trim($_POST['event_date'] ?? '');
    $endDate = trim($_POST['end_date'] ?? '');
    $category = trim($_POST['category'] ?? 'academic');
    $description = trim($_POST['description'] ?? '');
    $participants = trim($_POST['participants'] ?? '');
    $location = trim($_POST['location'] ?? '');

    if ($title === '' || $eventDate === '' || !in_array($category, ['academic', 'feeding', 'holiday', 'exam'], true)) {
        $errorMessage = 'Please complete the required event fields.';
    } elseif ($action === 'update_event' && $eventId <= 0) {
        $errorMessage = 'The selected calendar event could not be found.';
    } else {
        if ($action === 'update_event') {
            $statement = db()->prepare(
                'UPDATE calendar_events
                 SET title = :title,
                     event_date = :event_date,
                     end_date = :end_date,
                     category = :category,
                     description = :description,
                     participants = :participants,
                     location = :location
                 WHERE id = :id'
            );
            $statement->execute([
                'title' => $title,
                'event_date' => $eventDate,
                'end_date' => $endDate !== '' ? $endDate : null,
                'category' => $category,
                'description' => $description !== '' ? $description : null,
                'participants' => $participants !== '' ? $participants : null,
                'location' => $location !== '' ? $location : null,
                'id' => $eventId,
            ]);

            admin_set_flash('success', 'Calendar event updated successfully.');
        } else {
            $statement = db()->prepare(
                'INSERT INTO calendar_events (title, event_date, end_date, category, description, participants, location, created_by)
                 VALUES (:title, :event_date, :end_date, :category, :description, :participants, :location, :created_by)'
            );
            $statement->execute([
                'title' => $title,
                'event_date' => $eventDate,
                'end_date' => $endDate !== '' ? $endDate : null,
                'category' => $category,
                'description' => $description !== '' ? $description : null,
                'participants' => $participants !== '' ? $participants : null,
                'location' => $location !== '' ? $location : null,
                'created_by' => (int) $adminUser['id'],
            ]);

            admin_set_flash('success', 'Calendar event saved successfully.');
        }

        admin_redirect(admin_url('calendar.php'));
    }
}

$eventsStatement = db()->prepare('SELECT * FROM calendar_events ORDER BY event_date ASC, created_at ASC');
$eventsStatement->execute();
$events = $eventsStatement->fetchAll();

$upcomingEventsStmt = db()->prepare(
    'SELECT id, title, event_date, end_date, category, description, participants, location
     FROM calendar_events
     WHERE event_date >= :today
     ORDER BY event_date ASC
     LIMIT 6'
);
$upcomingEventsStmt->execute(['today' => (new DateTimeImmutable('today'))->format('Y-m-d')]);
$upcomingEvents = $upcomingEventsStmt->fetchAll();

$feedingEventStmt = db()->prepare(
    'SELECT id, title, event_date, end_date, category, description, participants, location
     FROM calendar_events
     WHERE category = :category AND event_date >= :today
     ORDER BY event_date ASC
     LIMIT 1'
);
$feedingEventStmt->execute([
    'category' => 'feeding',
    'today' => (new DateTimeImmutable('today'))->format('Y-m-d'),
]);
$feedingEvent = $feedingEventStmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calendar | AGAPE Admin</title>
    <link rel="stylesheet" href="<?= h(admin_url('assets/css/admin_style.css')); ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/header.php'; ?>
    <section class="admin-page-heading">
        <div>
            <h2>Academic Year Calendar</h2>
            <p><?= h(admin_current_academic_year()); ?> Academic Schedule &amp; Feeding Program</p>
        </div>
    </section>

    <section class="admin-card admin-calendar-card">
        <div class="admin-calendar-legend">
            <span><i class="legend-swatch is-academic"></i>Academic Events</span>
            <span><i class="legend-swatch is-feeding"></i>Feeding Program</span>
            <span><i class="legend-swatch is-holiday"></i>Holidays</span>
            <span><i class="legend-swatch is-exam"></i>Exams</span>
        </div>

        <?php if ($successMessage !== null): ?>
            <div class="admin-alert admin-alert-success"><?= h($successMessage); ?></div>
        <?php endif; ?>
        <?php if ($errorMessage !== null): ?>
            <div class="admin-alert admin-alert-error"><?= h($errorMessage); ?></div>
        <?php endif; ?>

        <div class="admin-calendar-controls">
            <button type="button" class="admin-button admin-button-secondary" data-calendar-prev>&lt;</button>
            <h3 id="calendar-month-label">Month Year</h3>
            <button type="button" class="admin-button admin-button-secondary" data-calendar-next>&gt;</button>
            <select data-calendar-filter>
                <option value="all">All Events</option>
                <option value="academic">Academic Events</option>
                <option value="feeding">Feeding Program</option>
                <option value="holiday">Holidays</option>
                <option value="exam">Exams</option>
            </select>
            <button type="button" class="admin-button admin-button-primary" data-open-calendar-modal>+ Add Event</button>
        </div>

        <div class="admin-calendar-grid" id="calendar-grid"></div>
    </section>

    <section class="admin-two-column-grid">
        <article class="admin-card">
            <div class="admin-card-header"><h3>Upcoming Events</h3></div>
            <div class="admin-upcoming-list">
                <?php if ($upcomingEvents !== []): ?>
                    <?php foreach ($upcomingEvents as $event): ?>
                        <div class="admin-upcoming-item">
                            <div class="admin-upcoming-content">
                                <div>
                                    <span class="event-dot <?= h('is-' . $event['category']); ?>"></span>
                                    <strong><?= h((string) $event['title']); ?></strong>
                                </div>
                                <span><?= h(admin_format_date((string) $event['event_date'])); ?></span>
                            </div>
                            <button type="button" class="admin-inline-button" data-open-calendar-edit="<?= h((string) $event['id']); ?>">Edit</button>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="admin-empty-state">No upcoming events scheduled.</div>
                <?php endif; ?>
            </div>
        </article>

        <article class="admin-card feeding-program-card">
            <div class="admin-card-header"><h3>Feeding Program Schedule</h3></div>
            <?php if ($feedingEvent !== false): ?>
                <strong><?= h((string) $feedingEvent['title']); ?></strong>
                <p>Next Date: <?= h(admin_format_date((string) $feedingEvent['event_date'])); ?></p>
                <p>Participants: <?= h((string) ($feedingEvent['participants'] ?? 'TBD')); ?></p>
                <p>Location: <?= h((string) ($feedingEvent['location'] ?? 'TBD')); ?></p>
                <button type="button" class="admin-inline-button" data-open-calendar-edit="<?= h((string) $feedingEvent['id']); ?>">Edit Event</button>
            <?php else: ?>
                <p>No upcoming feeding schedule recorded.</p>
            <?php endif; ?>
        </article>
    </section>

    <div class="admin-modal" id="calendar-event-modal" aria-hidden="true">
        <div class="admin-modal-card">
            <button type="button" class="admin-modal-close" data-close-modal>&times;</button>
            <h3 id="calendar-modal-title">Add Event</h3>
            <form method="post" class="admin-form-grid" id="calendar-event-form">
                <input type="hidden" name="action" value="create_event" id="calendar-event-action">
                <input type="hidden" name="event_id" value="" id="calendar-event-id">
                <div class="admin-form-field"><label>Event Title</label><input type="text" name="title" id="calendar-event-title" required></div>
                <div class="admin-form-field"><label>Date</label><input type="date" name="event_date" id="calendar-event-date" required></div>
                <div class="admin-form-field"><label>End Date</label><input type="date" name="end_date" id="calendar-event-end-date"></div>
                <div class="admin-form-field"><label>Category</label><select name="category" id="calendar-event-category"><option value="academic">Academic</option><option value="feeding">Feeding Program</option><option value="holiday">Holiday</option><option value="exam">Exam</option></select></div>
                <div class="admin-form-field"><label>Description</label><textarea name="description" id="calendar-event-description" rows="3"></textarea></div>
                <div class="admin-form-field"><label>Participants</label><input type="text" name="participants" id="calendar-event-participants"></div>
                <div class="admin-form-field"><label>Location</label><input type="text" name="location" id="calendar-event-location"></div>
                <button type="submit" class="admin-button admin-button-primary" id="calendar-submit-button">Save Event</button>
            </form>
        </div>
    </div>

    <script>
        window.adminPageData = {
            calendar: {
                events: <?= json_encode($events, JSON_UNESCAPED_UNICODE); ?>
            }
        };
    </script>
    <script src="<?= h(admin_url('assets/js/admin_main.js')); ?>"></script>
</main>
</div>
</div>
</body>
</html>
