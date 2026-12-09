<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$patients = $pdo->query("
    SELECT id,patient_code,full_name
    FROM patients ORDER BY full_name
")->fetchAll();

$appointments = $pdo->query("
    SELECT a.id,a.patient_id,a.appointment_date,
           p.full_name AS patient_name,
           u.full_name AS doctor_name,
           d.consultation_fee
    FROM appointments a
    JOIN patients p ON p.id=a.patient_id
    JOIN doctors d ON d.id=a.doctor_id
    JOIN users u ON u.id=d.user_id
    LEFT JOIN invoices i ON i.appointment_id=a.id
    WHERE a.status='completed' AND i.id IS NULL
    ORDER BY a.id DESC
")->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD']==='POST') {

    if (!is_string($_POST['csrf_token']??null)
        || !verify_csrf_token($_POST['csrf_token'])) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    try {

        $patientId = filter_var(
            $_POST['patient_id']??'',
            FILTER_VALIDATE_INT
        );

        $rawAppointment = $_POST['appointment_id']??'';

        $appointmentId = $rawAppointment===''
            ? null
            : filter_var($rawAppointment,FILTER_VALIDATE_INT);

        if (!$patientId || $patientId<1) {
            throw new DomainException('Select a patient.');
        }

        $extra = paise((string)($_POST['extra']??'0'));
        $discount = paise((string)($_POST['discount']??'0'));

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT id FROM patients WHERE id=?
        ");
        $stmt->execute([$patientId]);

        if (!$stmt->fetchColumn()) {
            throw new DomainException('Invalid patient.');
        }

        $consultation = paise((string)($_POST['consultation'] ?? '0'));

        if ($appointmentId!==null) {

            if (!$appointmentId || $appointmentId<1) {
                throw new DomainException('Invalid appointment.');
            }

            $stmt = $pdo->prepare("
                SELECT d.consultation_fee
                FROM appointments a
                JOIN doctors d ON d.id=a.doctor_id
                WHERE a.id=? AND a.patient_id=?
                  AND a.status='completed'
                FOR UPDATE
            ");

            $stmt->execute([$appointmentId,$patientId]);
            $fee = $stmt->fetchColumn();

            if ($fee===false) {
                throw new DomainException(
                    'Appointment must be completed and match the patient.'
                );
            }

            // Manual consultation fee permitted for authorized billing users.
        }

        $gross = $consultation+$extra;

        if ($gross>999999999999 || $gross<=0) {
            throw new DomainException('Invalid invoice total.');
        }

        if ($discount>=$gross) {
            throw new DomainException(
                'Discount must be less than invoice total.'
            );
        }

        $number = 'INV-'.date('Ymd').'-'.
            strtoupper(bin2hex(random_bytes(4)));

        $stmt = $pdo->prepare("
            INSERT INTO invoices
            (
                invoice_number,patient_id,appointment_id,
                total_amount,discount,status
            )
            VALUES (?,?,?,?,?,'unpaid')
        ");

        $stmt->execute([
            $number,$patientId,$appointmentId,
            decimalAmount($gross),
            decimalAmount($discount)
        ]);

        $id = (int)$pdo->lastInsertId();

        $pdo->commit();

        header('Location: /billing/view.php?id='.$id);
        exit;

    } catch (DomainException $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $ex->getMessage();

    } catch (PDOException $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Invoice creation failed: '.$ex->getCode());

        $error = (int)($ex->errorInfo[1]??0)===1062
            ? 'Duplicate invoice or appointment already billed.'
            : 'Unable to create invoice.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Create Invoice | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">
<style>
.field {margin-bottom:20px}
.field label {display:block;font-weight:600;margin-bottom:8px}
.field input,.field select {
width:100%;padding:13px;border:1px solid #cbd5e1;
border-radius:8px;box-sizing:border-box;font:inherit
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>Create Invoice</h1>
<p>Generate a patient billing record.</p>
</section>

<div class="hms-card" style="max-width:850px;margin:auto">

<?php if ($error): ?>
<p style="background:#fee2e2;color:#991b1b;padding:15px">
<?= e($error) ?>
</p>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
value="<?= e(csrf_token()) ?>">

<div class="field">
<label>Patient *</label>

<select name="patient_id" id="patient" required>
<option value="">Select Patient</option>

<?php foreach ($patients as $patient): ?>
<option value="<?= (int)$patient['id'] ?>">
<?= e($patient['patient_code']) ?> |
<?= e($patient['full_name']) ?>
</option>
<?php endforeach; ?>

</select>
</div>

<div class="field">
<label>Completed Appointment (Optional)</label>

<select name="appointment_id" id="appointment">
<option value="" data-fee="0">Standalone Invoice</option>

<?php foreach ($appointments as $appointment): ?>

<option value="<?= (int)$appointment['id'] ?>"
data-patient="<?= (int)$appointment['patient_id'] ?>"
data-fee="<?= e($appointment['consultation_fee']) ?>">

APT-<?= (int)$appointment['id'] ?> |
<?= e($appointment['patient_name']) ?> |
<?= e($appointment['doctor_name']) ?>

</option>

<?php endforeach; ?>

</select>
</div>

<div class="field">
<label>Consultation Fee (₹)</label>
<input type="number" name="consultation" id="consultation" min="0" max="9999999999.99" step="0.01" value="0.00" required>
</div>

<div class="field">
<label>Additional / Standalone Charges (₹)</label>
<input type="number" name="extra" id="extra"
min="0" max="9999999999.99" step="0.01" value="0" required>
</div>

<div class="field">
<label>Discount (₹)</label>
<input type="number" name="discount" id="discount"
min="0" max="9999999999.99" step="0.01" value="0" required>
</div>

<div style="background:#e0f2fe;padding:20px;border-radius:8px;margin-bottom:20px">
<h3>Estimated Net Payable: ₹<span id="total">0.00</span></h3>
</div>

<button class="hms-btn">Generate Invoice</button>

<a class="hms-btn hms-btn-secondary"
href="/billing/index.php">Cancel</a>

</form>
</div>
</main>

<script>
const appointment=document.getElementById('appointment');
const patient=document.getElementById('patient');

function calculate(){
    const option=appointment.selectedOptions[0];
    const fee=Number(document.getElementById('consultation').value||0);



    const extra=Number(document.getElementById('extra').value||0);
    const discount=Number(document.getElementById('discount').value||0);

    document.getElementById('total').textContent=
        (fee+extra-discount).toFixed(2);
}

appointment.addEventListener('change',()=>{
    const option=appointment.selectedOptions[0];
    document.getElementById('consultation').value=Number(option.dataset.fee||0).toFixed(2);
    if(option.dataset.patient){
        patient.value=option.dataset.patient;
    }
    calculate();
});

patient.addEventListener('change',()=>{
    appointment.value='';
    document.getElementById('consultation').value='0.00';
    calculate();
});

document.getElementById('consultation').addEventListener('input',calculate);
document.getElementById('extra').addEventListener('input',calculate);
document.getElementById('discount').addEventListener('input',calculate);
</script>

</body>
</html>
