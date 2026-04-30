<?php 
include 'auth/db.php';

$history_query = "
    SELECT h.routeslip_no, h.action, h.created_at AS user_name
    FROM routeslip_history h
    JOIN users u ON h.user_id = u.id
    ORDER BY h.created_at DESC
";
$stmt = $conn->prepare($history_query);
$stmt->execute();
$result = $stmt->get_result();

// Fetch all history records
$history_entries = [];
while ($row = $result->fetch_assoc()) {
    $history_entries[] = $row;
}
?>



<div class="col-md-12 col-lg-12">
    <div class="row">
        <div class="col-md-12 col-lg-12">
            <div class="card">
                <div class="flex-wrap card-header d-flex justify-content-between">
                    <div class="header-title">
                        <h4 class="mb-2 card-title">All Routeslip Progress</h4>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($history_entries)): ?>
                        <p class="text-muted">No progress entries found.</p>
                    <?php else: ?>
                        <?php foreach ($history_entries as $entry): ?>
                            <div class="mb-2 d-flex profile-media align-items-top">
                                <div class="mt-1 profile-dots-pills border-primary"></div>
                                <div class="ms-4">
                                    <h6 class="mb-1">
                                        <?= htmlspecialchars("Routeslip #{$entry['routeslip_no']} - {$entry['action']}") ?>
                                    </h6>
                                    <span class="mb-0 text-muted">
                                        <?= htmlspecialchars($entry['user_name']) ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
