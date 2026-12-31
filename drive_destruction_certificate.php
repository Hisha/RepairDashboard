<?php
require_once __DIR__ . '/bootstrap.php';
require_once APP_ROOT . '/bin/Model/DriveDestruction.php';

$drive = new DriveDestruction();

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    exit('Invalid record ID.');
}

$record = $drive->getRecordById($id);
if (!$record) {
    exit('Record not found.');
}

$auditEntries = $drive->getAuditEntries($id);

$isVoided = ($record['status'] === 'Voided');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Drive Destruction Certificate - Record #<?php echo h($record['id']); ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="certificate-wrap">
        <div class="top-bar">
            <button class="print-btn" onclick="window.print()">Print Certificate</button>
        </div>

        <div class="header">
            <h1>Drive Destruction Certificate</h1>
            <h2>Record #<?php echo h($record['id']); ?></h2>
        </div>

        <?php if ($isVoided): ?>
            <div class="void-banner">
                VOIDED RECORD
                <?php if (!empty($record['void_reason'])): ?>
                    <br>
                    Reason: <?php echo h($record['void_reason']); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="section-title">Item Information</div>
        <table class="detail-table">
            <tr>
                <th>Part Number</th>
                <td><?php echo h($record['part_number']); ?></td>
            </tr>
            <tr>
                <th>Serial Number</th>
                <td><?php echo h($record['serial_number']); ?></td>
            </tr>
            <tr>
                <th>NIIN</th>
                <td><?php echo h($record['niin']); ?></td>
            </tr>
            <tr>
                <th>Description</th>
                <td><?php echo h($record['description']); ?></td>
            </tr>
            <tr>
                <th>Quantity</th>
                <td><?php echo h($record['quantity'] ?: 1); ?></td>
            </tr>
        </table>

        <div class="section-title">Destruction Information</div>
        <table class="detail-table">
            <tr>
                <th>Destruction Method</th>
                <?php
                $methodMap = [
                    'Both' => 'Degaussed and Punched',
                    'Degauss' => 'Degaussed',
                    'Punch' => 'Punched',
                    'Shredded' => 'Shredded'
                ];
                
                $methodDisplay = $methodMap[$record['destruction_method']] ?? $record['destruction_method'];
                ?>
                <td><?php echo h($methodDisplay); ?></td>
            </tr>
            <tr>
                <th>Date of Destruction</th>
                <td><?php echo h($record['destruction_date']); ?></td>
            </tr>
            <tr>
                <th>Status</th>
                <td><?php echo h($record['status']); ?></td>
            </tr>
            <tr>
                <th>Notes</th>
                <td><?php echo nl2br(h($record['notes'])); ?></td>
            </tr>
            <?php if ($isVoided): ?>
                <tr>
                    <th>Void Reason</th>
                    <td><?php echo nl2br(h($record['void_reason'])); ?></td>
                </tr>
                <tr>
                    <th>Voided By / At</th>
                    <td>
                        <?php echo h($record['voided_by']); ?>
                        <?php if (!empty($record['voided_at'])): ?>
                            <br><?php echo h($record['voided_at']); ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endif; ?>
        </table>

        <div class="section-title">Certification Statement</div>
        <div class="statement-box">
            I certify that the media identified above was processed for destruction using the method listed on this record,
            in accordance with local procedures and applicable requirements for rendering the media unusable and unsuitable
            for reuse. The signatures below attest to the destruction action and witness/approval of the recorded event.
        </div>

        <div class="signature-grid">
            <div class="signature-block">
                <div class="signature-label">Destroyer</div>

                <?php if (!empty($record['destroyer_signature_path']) && file_exists(APP_ROOT . '/' . $record['destroyer_signature_path'])): ?>
                    <img
                        src="<?php echo h($record['destroyer_signature_path']); ?>"
                        alt="Destroyer Signature"
                        class="signature-image"
                    >
                <?php endif; ?>

                <div class="signature-meta">
                    <strong>Name:</strong> <?php echo h($record['destroyer_name']); ?><br>
                    <strong>Signed At:</strong> <?php echo h($record['destroyer_signed_at']); ?>
                </div>
            </div>

            <div class="signature-block">
                <div class="signature-label">Witness / Approver</div>

                <?php if (!empty($record['witness_signature_path']) && file_exists(APP_ROOT . '/' . $record['witness_signature_path'])): ?>
                    <img
                        src="<?php echo h($record['witness_signature_path']); ?>"
                        alt="Witness Signature"
                        class="signature-image"
                    >
                <?php endif; ?>

                <div class="signature-meta">
                    <strong>Name:</strong> <?php echo h($record['witness_name']); ?><br>
                    <strong>Signed At:</strong> <?php echo h($record['witness_signed_at']); ?>
                </div>
            </div>
        </div>

        <div class="section-title">Record Tracking</div>
        <table class="detail-table">
            <tr>
                <th>Created By</th>
                <td><?php echo h($record['created_by']); ?></td>
            </tr>
            <tr>
                <th>Created At</th>
                <td><?php echo h($record['created_at']); ?></td>
            </tr>
            <tr>
                <th>Last Updated</th>
                <td><?php echo h($record['updated_at']); ?></td>
            </tr>
        </table>

        <div class="section-title">Audit Trail</div>
        <table class="audit-table">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Action</th>
                    <th>Performed By</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($auditEntries)): ?>
                    <tr>
                        <td colspan="4">No audit entries found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($auditEntries as $entry): ?>
                        <tr>
                            <td><?php echo h($entry['action_timestamp']); ?></td>
                            <td><?php echo h($entry['action']); ?></td>
                            <td><?php echo h($entry['performed_by']); ?></td>
                            <td><?php echo nl2br(h($entry['details'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="footer-note">
            This certificate was generated from the Drive Destruction Log dashboard.
        </div>
    </div>
</body>
</html>