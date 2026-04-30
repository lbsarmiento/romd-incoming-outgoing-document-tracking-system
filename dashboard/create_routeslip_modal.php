<?php
include "auth/db.php";

// Add required libraries
?>

<?php
$users = [];
$userQuery = "SELECT fullname FROM users";
try {
    $stmt = $conn->prepare($userQuery);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
} catch (Exception $e) {
    die("Error fetching users: " . $e->getMessage());
}
?>

<?php
function fetchTableData($conn, $tableName, $columnName) {
    $data = [];
    try {
        $query = "SELECT $columnName FROM $tableName";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
    } catch (Exception $e) {
        echo "Error fetching data from $tableName: " . $e->getMessage();
    }
    return $data;
}

// Call the function for each table
$docTypes = fetchTableData($conn, 'doc_type', 'document_types');
$urgencyTypes = fetchTableData($conn, 'urgency_type', 'urgency');
$statusTypes = fetchTableData($conn, 'status_type', 'status');
$actionTakenTypes = fetchTableData($conn, 'action_taken_type', 'action_taken');
$papsTags = fetchTableData($conn, 'paps_tag', 'tag');
?>


<div class="container mt-5 text-gray">
    <!-- Modal Structure -->
    <div class="modal fade" id="createRouteslipModal" tabindex="-1" aria-labelledby="createRouteslipModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="createRouteslipModalLabel">Create New Routeslip</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form action="save_routeslips.php" method="POST" enctype="multipart/form-data">
                        <?= Auth::csrfField() ?>
                        <div class="row mb-2">
                            <div class="col">
                                <label class="form-label" for="routeslipNo">Route Slip No.</label>
                                <div class="input-group">
                                    <input 
                                        type="text" 
                                        class="form-control" 
                                        id="routeslipNo" 
                                        name="routeslip_no" 
                                        required
                                        minlength="6"
                                        maxlength="120"
                                        oninput="formatRouteslip(this)" 
                                    >
                                    <div class="invalid-feedback">
                                        Please provide a valid routeslip number (6 to 8 characters).
                                    </div>
                                </div>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" id="unassignedRouteslip">
                                    <label class="form-check-label" for="unassignedRouteslip">
                                        This is an unassigned routeslip
                                    </label>
                                </div>
                                <script type="text/javascript">
                                    function formatRouteslip(input) {
                                        if (!document.getElementById('unassignedRouteslip').checked) {
                                            let value = input.value.replace(/[^a-zA-Z0-9.\-]/g, ''); // may letters na siya kasi makulit yung dalawa
                                            input.value = value;
                                        }
                                    }

                                    async function getNextUnassignedNumber() {
                                        try {
                                            const response = await fetch('get_next_unassigned.php');
                                            const data = await response.json();
                                            const nextNumber = data.next_number.toString().padStart(3, '0');
                                            return `ROMD-${nextNumber}`;
                                        } catch (error) {
                                            console.error('Error fetching next number:', error);
                                            return 'ROMD-001'; // Fallback value
                                        }
                                    }

                                    document.getElementById('unassignedRouteslip').addEventListener('change', async function() {
                                        const routeslipInput = document.getElementById('routeslipNo');
                                        if (this.checked) {
                                            const nextNumber = await getNextUnassignedNumber();
                                            routeslipInput.value = nextNumber;
                                            routeslipInput.readOnly = true;
                                            routeslipInput.classList.remove('is-invalid');
                                            routeslipInput.classList.add('is-valid');
                                        } else {
                                            routeslipInput.value = '';
                                            routeslipInput.readOnly = false;
                                            routeslipInput.classList.remove('is-valid', 'is-invalid');
                                        }
                                    });
                                </script>
                            </div>
                            <div class="col">
                                 <label class="form-label" for="received">Received (Date and Time)</label>
                            <input type="datetime-local" class="form-control" id="received" name="received" required>
                            </div>
                            <div class="col">
                                <label class="form-label" for="documentType">Document Type</label>
                            <select class="form-control" id="documentType" name="document_type" required>
                                <?php foreach ($docTypes as $docType): ?>
                                                        <option value="<?= htmlspecialchars($docType['document_types']) ?>"><?= htmlspecialchars($docType['document_types']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            </div>
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <label class="form-label" for="papsTag">PAPs Tag</label>
                                <select class="form-control" id="papsTag" name="paps_tag" required>
                                    <option value="">Select PAPs Tag</option>
                                    <?php foreach ($papsTags as $papsTag): ?>
                                        <option value="<?= htmlspecialchars($papsTag['tag']) ?>"><?= htmlspecialchars($papsTag['tag']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col">
                                 <label class="form-label" for="memoNo">Memo No.</label>
                                <input type="text" class="form-control" id="memoNo" name="memo_no" placeholder="If not Memo, put (-) " required>
                            </div>
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <label class="form-label" for="subject">Subject</label>
                                <input type="text" class="form-control" id="subject" name="subject" autocomplete="off" required>
                                <div id="subjectSuggestions" class="list-group position-absolute"></div>
                            </div>
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <label class="form-label" for="from">From</label>
                                <input type="text" class="form-control" id="from" name="from" placeholder="From what office" required>
                            </div>
                            <div class="col">
                                 <label class="form-label" for="signatory">Signatory</label>
                                <input type="text" class="form-control" id="signatory" name="signatory" placeholder="Signatory of the letter" required>
                            </div>
                        </div>
                        <div class="row mb-2">
                            <div class="col">
                                <label class="form-label" for="dateOfDocuments">Date of Documents</label>
                                <input type="date" class="form-control" id="dateOfDocuments" name="date_of_documents" required>
                            </div>
                            <div class="col">
                                 <label class="form-label" for="reference">Reference</label>
                                <input type="text" class="form-control" id="reference" name="reference" placeholder="Put (-) if no scanned reference yet" required>
                            </div>
                        </div>

                        <div class="row mb-2">
                            <!-- 
                            <div class="col">
                                <label class="form-label" for="assignedTo">Assigned Focal</label>
                                <select class="form-control" id="focalAssigned" name="focal_assigned">
                                                  <option value=""></option>
                                                <?php foreach ($users as $user): ?>
                                                    <option value="<?= htmlspecialchars($user['fullname']) ?>">
                                                        <?= htmlspecialchars($user['fullname']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                                </select>
                            </div>
                            -->

                            <input type="hidden" name="focal_assigned" value="">
                            <!-- 
                            <div class="col">
                                <label class="form-label" for="urgency">Urgency</label>
                                <select class="form-control" id="urgency" name="urgency" required>
                                    <option value=""></option>
                                    <?php foreach ($urgencyTypes as $urgencyType): ?>
                                                        <option value="<?= htmlspecialchars($urgencyType['urgency']) ?>"><?= htmlspecialchars($urgencyType['urgency']) ?></option>
                                <?php endforeach; ?>
                                </select>
                            </div>
                            -->
                            <!--
                            <div class="col">
                                <label class="form-label" for="status">Status</label>
                                <select class="form-control" id="status" name="status">
                                    <?php foreach ($statusTypes as $statusType): ?>
                                                        <option value="<?= htmlspecialchars($statusType['status']) ?>"><?= htmlspecialchars($statusType['status']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            -->
                            <input type="hidden" name="status" value="">
                        </div>
                        <!--
                        <div class="row mb-2">
                            <div class="col">
                                <label class="form-label" for="startDate">Start Date</label>
                                <input type="date" class="form-control" id="startDate" name="start_date" required>
                            </div>
                        </div>
                            -->
                        <div class="row mb-2">
                            <!--
                            <div class="col">
                                <label class="form-label" for="drafts">Drafts</label>
                                <input type="text" class="form-control" id="drafts" name="drafts">
                            </div>
                            -->
                            <!--
                            <div class="col">
                                <label class="form-label" for="scannedCopy">Scanned Copy</label>
                                <input type="text" class="form-control" id="scannedCopy" name="scanned_copy">
                            </div>
                            <input type="hidden" name="status">
                        -->
                            <input type="hidden" name="scanned_copy">
                        </div>
                        <!--
                        <div class="form-group">
                            <label class="form-label" for="actionsTaken">Actions Taken</label>
                            <select class="form-control" id="actionsTaken" name="actions_taken" required>
                                <option value=""></option>
                                <?php foreach ($actionTakenTypes as $actionTakenType): ?>
                                                        <option value="<?= htmlspecialchars($actionTakenType['action_taken']) ?>"><?= htmlspecialchars($actionTakenType['action_taken']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        -->
                            <input type="hidden" name="actions_taken" value="For Instruction">
                        <!--
                        <div class="form-group">
                            <label class="form-label" for="instructions">Instructions</label>
                            <textarea class="form-control" id="instructions" name="instructions" rows="5"></textarea>
                        </div>
                        -->
                            <input type="hidden" name="instructions" value="">
                            <input type="hidden" name="remarks" value="">
                        <!-- Existing form fields -->
                        <input type="hidden" id="connect_routeslips" name="connect_routeslips" value="no">
                        <!-- Other fields -->

                        <button type="button" class="btn btn-primary" id="submitButton">Submit</button>
                        <button type="button" class="btn btn-danger" id="resetButton">Cancel</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-dark" id="confirmModalLabel">Confirm Submission</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-dark">
                Are you sure you want to submit this routeslip?
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmSubmit">Yes, Submit</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const subjectInput = document.getElementById('subject');
    const suggestionsContainer = document.getElementById('subjectSuggestions');

    subjectInput.addEventListener('input', function () {
        const query = subjectInput.value.trim();

        if (query.length > 2) {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'fetch_subjects.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function () {
                if (xhr.status === 200) {
                    const results = JSON.parse(xhr.responseText);
                    suggestionsContainer.innerHTML = ''; // Clear suggestions

                    if (results.length > 0) {
                        results.forEach(subject => {
                            const suggestionItem = document.createElement('a');
                            suggestionItem.href = '#';
                            suggestionItem.classList.add('list-group-item', 'list-group-item-action');
                            suggestionItem.textContent = subject.r_subject;
                            suggestionItem.addEventListener('click', function (e) {
                                e.preventDefault();
                                subjectInput.value = subject.r_subject;
                                suggestionsContainer.innerHTML = ''; // Clear suggestions
                            });
                            suggestionsContainer.appendChild(suggestionItem);
                        });
                    } else {
                        suggestionsContainer.innerHTML = '<p class="list-group-item text-muted">No matches found</p>';
                    }
                }
            };
            xhr.send('query=' + encodeURIComponent(query));
        } else {
            suggestionsContainer.innerHTML = ''; // Clear suggestions if input is short
        }
    });

    document.addEventListener('click', function (e) {
        if (!suggestionsContainer.contains(e.target) && e.target !== subjectInput) {
            suggestionsContainer.innerHTML = ''; // Clear suggestions if clicked outside
        }
    });
});
</script>
<script>
document.querySelector('form').addEventListener('submit', function (e) {
    e.preventDefault(); // Prevent form submission
    const subjectInput = document.getElementById('subject').value.trim();
    
    if (subjectInput.length > 0) {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'check_subject.php', true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onload = function () {
            if (xhr.status === 200) {
                const response = JSON.parse(xhr.responseText);
                
                if (response.exists) {
                    const routeslips = response.routeslips.map(r_no => 
                        `<span class="badge bg-primary mx-1">Routeslip #${r_no}</span>`
                    ).join(' ');

                    const modalContent = `
                        <div class="modal fade" id="subjectConflictModal" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Subject Conflict</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p>The subject "<strong>${subjectInput}</strong>" already exists in the following Routeslips:</p>
                                        <p>${routeslips}</p>
                                        <p>Is this connected to one of these Routeslips?</p>
                                        <p>Note: If Yes, it will proceed and the routeslip will connected to other routeslips. If No, it will proceed and the routeslips will not connect to other routeslips</p>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-primary" id="confirmConnection">Yes</button>
                                        <button type="button" class="btn btn-secondary" id="confirmConnection2">No</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;

                    document.body.insertAdjacentHTML('beforeend', modalContent);
                    const modal = new bootstrap.Modal(document.getElementById('subjectConflictModal'));
                    modal.show();

                    document.getElementById('confirmConnection').addEventListener('click', function () {
                    document.getElementById('connect_routeslips').value = 'yes'; // User chose to connect
                    modal.hide();
                    e.target.submit(); // Proceed with form submission
                });
                    document.getElementById('confirmConnection2').addEventListener('click', function () {
                    document.getElementById('connect_routeslips').value = 'no'; // User chose not to connect
                    modal.hide();
                    e.target.submit(); // Proceed with form submission
                });
                } else {
                    e.target.submit(); // If no conflict, submit the form
                }
            }
        };
        xhr.send('subject=' + encodeURIComponent(subjectInput));
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const routeslipInput = document.getElementById('routeslipNo');
    const feedback = routeslipInput.nextElementSibling;

    routeslipInput.addEventListener('input', function () {
        const value = routeslipInput.value;

        // Check for length validity
        if (value.length < 3) {
            routeslipInput.classList.add('is-invalid');
            feedback.textContent = 'Routeslip number must be 6 to 7 characters long.';
            return;
        } else {
            routeslipInput.classList.remove('is-invalid');
        }

        // AJAX call to check for routeslip existence
        if (value.length >= 6 && value.length <= 7) {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'check_routeslip.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function () {
                if (xhr.status === 200) {
                    if (xhr.responseText === 'exists') {
                        routeslipInput.classList.add('is-invalid');
                        feedback.textContent = 'Routeslip number already exists.';
                    } else if (xhr.responseText === 'available') {
                        routeslipInput.classList.remove('is-invalid');
                        routeslipInput.classList.add('is-valid');
                    }
                }
            };
            xhr.send('routeslip_no=' + encodeURIComponent(value));
        }
    });
});
</script>

<style>
/* Ensure proper modal stacking */
.modal-backdrop + .modal-backdrop {
    z-index: 1060;
}
.modal:nth-of-type(even) {
    z-index: 1065;
}
</style>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const submitButton = document.getElementById("submitButton");
    const resetButton = document.getElementById("resetButton");
    const confirmSubmit = document.getElementById("confirmSubmit");
    const createModal = document.getElementById('createRouteslipModal');
    const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));
    const form = document.querySelector('form');

    // Reset form when cancel button is clicked
    resetButton.addEventListener("click", function() {
        form.reset();
        bootstrap.Modal.getInstance(createModal).hide();
    });

    // Show confirmation modal when submit button is clicked
    submitButton.addEventListener("click", function (event) {
        // Check form validity before showing modal
        if (form.checkValidity()) {
            confirmModal.show();
        } else {
            form.reportValidity();
        }
    });

    // Handle form submission when confirmed
    confirmSubmit.addEventListener("click", function () {
        // Change button text and disable
        confirmSubmit.innerHTML = `
            <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
            Submitting...
        `;
        confirmSubmit.disabled = true;
        submitButton.disabled = true;

        // Hide only confirmation modal and submit form after a short delay
        setTimeout(() => {
            confirmModal.hide();
            submitButton.innerHTML = `
                <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                Submitting...
            `;
            form.submit();
        }, 1000);
    });
});
</script>