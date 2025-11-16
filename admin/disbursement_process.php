<?php
/**
 * Process Loan Disbursement - API Endpoint
 * Enhanced with professional PDF (compressed to 1 page) and preview modal
 */

require_once '../config/database.php';
require_once '../config/auth.php';
require_once '../vendor/autoload.php'; // For dompdf

use Dompdf\Dompdf;
use Dompdf\Options;

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

// Set proper JSON header
header('Content-Type: application/json; charset=utf-8');

// Only handle POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method'], JSON_UNESCAPED_UNICODE);
    exit;
}

$application_id = $_POST['id'] ?? null;

if (!$application_id) {
    echo json_encode(['status' => 'error', 'message' => 'Application ID required'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Get application details
$stmt = $db->prepare("
    SELECT la.*, c.first_name, c.last_name, c.client_id, c.email, 
           c.contact_number, c.date_of_birth, c.street_address, c.barangay, 
           c.city, c.province, c.zip_code, c.occupation, c.employer_name
    FROM loan_applications la
    JOIN clients c ON la.client_id = c.client_id
    WHERE la.application_id = ?
");
$stmt->execute([$application_id]);
$application = $stmt->fetch();

if (!$application) {
    echo json_encode(['status' => 'error', 'message' => 'Application not found'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Check if application is approved and ready for disbursement
if ($application['application_status'] !== 'approved') {
    echo json_encode(['status' => 'error', 'message' => 'Only approved applications can be disbursed'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($application['disbursement_status'] === 'disbursed') {
    echo json_encode(['status' => 'error', 'message' => 'This application has already been disbursed'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($application['disbursement_status'] !== 'ready') {
    echo json_encode(['status' => 'error', 'message' => 'This application is not ready for disbursement'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db->beginTransaction();
    
    // Calculate amounts
    $principal = $application['loan_amount'];
    $interest_rate = $application['interest_rate'];
    $interest_amount = ($principal * $interest_rate) / 100;
    $disbursement_amount = $principal - $interest_amount;
    
    // Determine term and payment amounts
    if ($application['payment_frequency'] === 'daily') {
        $term_days = $application['term_days'];
        $term_months = null;
        $daily_payment = $principal / $term_days;
        $monthly_payment = null;
    } else {
        $term_months = $application['term_months'];
        $term_days = null;
        $monthly_payment = $principal / $term_months;
        $daily_payment = null;
    }
    
    // Calculate dates
    $disbursement_date = date('Y-m-d');
    $start_date = date('Y-m-d');
    
    if ($application['payment_frequency'] === 'daily') {
        $due_date = date('Y-m-d', strtotime("+{$term_days} days"));
    } else {
        $due_date = date('Y-m-d', strtotime("+{$term_months} months"));
    }
    
    // Update application disbursement status
    $current_notes = $application['admin_notes'] ?? '';
    $disbursement_note = "\n\nDisbursed on " . date('Y-m-d H:i:s') . " by " . $admin_name . 
                       ". Disbursement amount: ₱" . number_format($disbursement_amount, 2);
    $updated_notes = $current_notes . $disbursement_note;

    $stmt = $db->prepare("
        UPDATE loan_applications 
        SET disbursement_status = 'disbursed',
            disbursement_date = CURRENT_TIMESTAMP,
            admin_notes = ?
        WHERE application_id = ?
    ");
    $stmt->execute([$updated_notes, $application_id]);
    
    // Create loan record
    $stmt = $db->prepare("
        INSERT INTO loans (
            application_id, client_id, 
            principal_amount, interest_rate, 
            term_days, term_months, payment_frequency,
            total_interest, total_amount,
            daily_payment, monthly_payment,
            outstanding_balance, loan_status,
            disbursement_date, start_date, due_date
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)
    ");
    
    $stmt->execute([
        $application_id,
        $application['client_id'],
        $principal,
        $interest_rate,
        $term_days,
        $term_months,
        $application['payment_frequency'],
        $interest_amount,
        $principal,
        $daily_payment,
        $monthly_payment,
        $principal,
        $disbursement_date,
        $start_date,
        $due_date
    ]);
    
    $loan_id = $db->lastInsertId();
    
    // Create payment schedule
    $remaining_principal = $principal;
    
    if ($application['payment_frequency'] === 'daily') {
        for ($i = 1; $i <= $term_days; $i++) {
            $due_date_schedule = date('Y-m-d', strtotime("+{$i} days", strtotime($disbursement_date)));
            $principal_per_payment = $principal / $term_days;
            $interest_per_payment = 0;
            $remaining_principal -= $principal_per_payment;
            
            $stmt = $db->prepare("
                INSERT INTO payment_schedule (
                    loan_id, payment_number, due_date, 
                    scheduled_amount, principal_amount, interest_amount,
                    payment_status, remaining_principal
                ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)
            ");
            $stmt->execute([
                $loan_id, 
                $i, 
                $due_date_schedule, 
                $daily_payment,
                $principal_per_payment,
                $interest_per_payment,
                max(0, $remaining_principal)
            ]);
        }
    } else {
        for ($i = 1; $i <= $term_months; $i++) {
            $due_date_schedule = date('Y-m-d', strtotime("+{$i} months", strtotime($disbursement_date)));
            $principal_per_payment = $principal / $term_months;
            $interest_per_payment = 0;
            $remaining_principal -= $principal_per_payment;
            
            $stmt = $db->prepare("
                INSERT INTO payment_schedule (
                    loan_id, payment_number, due_date, 
                    scheduled_amount, principal_amount, interest_amount,
                    payment_status, remaining_principal
                ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)
            ");
            $stmt->execute([
                $loan_id, 
                $i, 
                $due_date_schedule, 
                $monthly_payment,
                $principal_per_payment,
                $interest_per_payment,
                max(0, $remaining_principal)
            ]);
        }
    }
    
    // Generate Loan Agreement PDF
    $agreement_data = [
        'loan_id' => $loan_id,
        'application_id' => $application_id,
        'client_name' => $application['first_name'] . ' ' . $application['last_name'],
        'client_address' => implode(', ', array_filter([
            $application['street_address'],
            $application['barangay'],
            $application['city'],
            $application['province'],
            $application['zip_code']
        ])),
        'client_contact' => $application['contact_number'],
        'client_dob' => $application['date_of_birth'],
        'client_occupation' => $application['occupation'],
        'employer_name' => $application['employer_name'],
        'principal_amount' => $principal,
        'interest_rate' => $interest_rate,
        'interest_amount' => $interest_amount,
        'disbursement_amount' => $disbursement_amount,
        'total_amount' => $principal,
        'payment_frequency' => $application['payment_frequency'],
        'term_days' => $term_days,
        'term_months' => $term_months,
        'daily_payment' => $daily_payment,
        'monthly_payment' => $monthly_payment,
        'disbursement_date' => $disbursement_date,
        'start_date' => $start_date,
        'due_date' => $due_date,
        'admin_name' => $admin_name,
        'agreement_date' => date('F j, Y'),
        'agreement_number' => 'RFCC-LA-' . date('Y') . '-' . str_pad($loan_id, 6, '0', STR_PAD_LEFT)
    ];
    
    // Generate PDF
    $pdf_content = generateLoanAgreementPDF($agreement_data);
    $filename = "loan_agreement_{$agreement_data['agreement_number']}.pdf";
    
    // Upload to Supabase Storage
    $supabase_url = uploadToSupabaseStorage($pdf_content, $filename);
    
    // Get file size for database
    $file_size = strlen($pdf_content);
    
    // Store document record in database
    $stmt = $db->prepare("
        INSERT INTO loan_documents (
            loan_id, 
            client_id,
            document_type, 
            document_name, 
            file_name,
            supabase_url,
            file_size,
            mime_type,
            created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $stmt->execute([
        $loan_id,
        $application['client_id'],
        'loan_agreement',
        'Loan Agreement - ' . $agreement_data['agreement_number'],
        $filename,
        $supabase_url,
        $file_size,
        'application/pdf',
        $admin_name
    ]);
    
    $document_id = $db->lastInsertId();
    
    // Log activity
    $stmt = $db->prepare("
        INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description)
        VALUES (?, 'DISBURSE', 'loan_applications', ?, ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        $application_id,
        "Disbursed loan application #" . $application_id . " and created loan #" . $loan_id . 
        " - Disbursement: ₱" . number_format($disbursement_amount, 2) . 
        " - Agreement: " . $agreement_data['agreement_number']
    ]);
    
    $db->commit();
    
    // Send email notification
    $emailSent = false;
    $emailMessage = '';
    
    if ($application['email']) {
        try {
            require_once 'email_functions_phpmailer.php';
            
            $clientFullName = $application['first_name'] . ' ' . $application['last_name'];
            $term = $application['payment_frequency'] === 'daily' ? $application['term_days'] : $application['term_months'];
            
            $emailSent = sendDisbursementEmail(
                $application['email'],
                $clientFullName,
                $application_id,
                $loan_id,
                $principal,
                $interest_rate,
                $disbursement_amount,
                $principal,
                $application['payment_frequency'],
                $term,
                $supabase_url
            );
            
            if ($emailSent) {
                $emailMessage = "Email notification sent to " . $application['email'];
            } else {
                $emailMessage = "Email notification failed";
            }
        } catch (Exception $e) {
            error_log("Email sending failed: " . $e->getMessage());
            $emailMessage = "Email notification failed";
        }
    } else {
        $emailMessage = "No email address on file";
    }
    
    // Return success with PDF URL for preview
    echo json_encode([
        'status' => 'success',
        'message' => 'Loan disbursed successfully!',
        'loan_id' => $loan_id,
        'agreement_number' => $agreement_data['agreement_number'],
        'pdf_url' => $supabase_url,
        'client_name' => $agreement_data['client_name'],
        'disbursement_amount' => number_format($disbursement_amount, 2),
        'email_status' => $emailMessage,
        'email_sent' => $emailSent
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

/**
 * Generate COMPRESSED Loan Agreement PDF (ONE PAGE) for Rosario Financing Credit Corporation
 */
function generateLoanAgreementPDF($data) {
    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans');
    
    $dompdf = new Dompdf($options);
    
    $frequency_text = $data['payment_frequency'] === 'daily' ? 
        "{$data['term_days']} days" : 
        "{$data['term_months']} months";
    
    $payment_amount = $data['payment_frequency'] === 'daily' ? 
        $data['daily_payment'] : 
        $data['monthly_payment'];
    
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Loan Agreement - ' . $data['agreement_number'] . '</title>
        <style>
            @page { margin: 25px; }
            body { 
                font-family: "DejaVu Sans", sans-serif; 
                line-height: 1.3; 
                color: #000;
                font-size: 8px;
            }
            .header { 
                text-align: center; 
                border-bottom: 2px solid #1e40af; 
                padding-bottom: 8px; 
                margin-bottom: 12px;
            }
            .company-name {
                font-size: 14px;
                font-weight: bold;
                color: #1e40af;
                margin-bottom: 2px;
            }
            .company-tagline {
                font-size: 7px;
                color: #666;
                font-style: italic;
            }
            .document-title {
                font-size: 12px;
                font-weight: bold;
                margin: 6px 0 2px 0;
            }
            .agreement-number {
                font-size: 8px;
                color: #1e40af;
                font-weight: bold;
            }
            .section { 
                margin-bottom: 10px;
            }
            .section-title {
                font-size: 9px;
                font-weight: bold;
                color: #1e40af;
                border-bottom: 1px solid #ccc;
                padding-bottom: 2px;
                margin-bottom: 5px;
            }
            .info-box {
                background: #f8f9fa;
                border-left: 3px solid #1e40af;
                padding: 6px;
                margin: 6px 0;
            }
            .info-box p {
                margin: 3px 0;
                line-height: 1.4;
            }
            .info-label {
                font-weight: bold;
                display: inline-block;
                width: 90px;
                font-size: 7px;
            }
            .info-value {
                font-size: 7px;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin: 6px 0;
            }
            table th {
                background: #1e40af;
                color: white;
                padding: 4px;
                text-align: left;
                font-size: 7px;
                font-weight: bold;
            }
            table td {
                padding: 4px;
                border-bottom: 1px solid #ddd;
                font-size: 7px;
            }
            table tr:nth-child(even) {
                background: #f8f9fa;
            }
            .terms-box {
                background: #fffbeb;
                border: 1px solid #fbbf24;
                padding: 6px;
                margin: 8px 0;
                font-size: 7px;
            }
            .terms-box ol {
                margin: 4px 0;
                padding-left: 12px;
            }
            .terms-box li {
                margin: 2px 0;
                line-height: 1.3;
            }
            .signature-area { 
                margin-top: 15px;
            }
            .signature-box {
                width: 48%;
                display: inline-block;
                vertical-align: top;
                font-size: 7px;
            }
            .signature-box.right {
                float: right;
            }
            .signature-line { 
                border-top: 1px solid #000; 
                margin-top: 25px;
                padding-top: 3px;
            }
            .footer { 
                margin-top: 15px; 
                padding-top: 8px;
                border-top: 1px solid #ccc;
                font-size: 6px; 
                color: #666; 
                text-align: center;
            }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company-name">ROSARIO FINANCING CREDIT CORPORATION</div>
            <div class="company-tagline">"Your Trusted Partner in Financial Growth"</div>
            <div class="document-title">LOAN AGREEMENT</div>
            <div class="agreement-number">Agreement No: ' . $data['agreement_number'] . '</div>
        </div>

        <div class="section">
            <p style="margin-bottom: 6px; font-size: 7px;">
                This Loan Agreement is made on <strong>' . $data['agreement_date'] . '</strong> in Rosario, Batangas, Philippines, between:
            </p>
            
            <div class="info-box">
                <p><span class="info-label">LENDER:</span> <span class="info-value">Rosario Financing Credit Corporation</span></p>
                <p><span class="info-label">BORROWER:</span> <span class="info-value">' . strtoupper($data['client_name']) . '</span></p>
                <p><span class="info-label">Date of Birth:</span> <span class="info-value">' . date('M j, Y', strtotime($data['client_dob'])) . '</span></p>
                <p><span class="info-label">Address:</span> <span class="info-value">' . $data['client_address'] . '</span></p>
                <p><span class="info-label">Contact:</span> <span class="info-value">' . $data['client_contact'] . '</span></p>
                ' . ($data['client_occupation'] ? '<p><span class="info-label">Occupation:</span> <span class="info-value">' . $data['client_occupation'] . '</span></p>' : '') . '
            </div>
        </div>

        <div class="section">
            <div class="section-title">LOAN PARTICULARS</div>
            <table>
                <tr>
                    <th>DESCRIPTION</th>
                    <th style="text-align: right;">AMOUNT</th>
                </tr>
                <tr>
                    <td><strong>Principal Amount</strong></td>
                    <td style="text-align: right;"><strong>₱' . number_format($data['principal_amount'], 2) . '</strong></td>
                </tr>
                <tr>
                    <td>Interest Rate</td>
                    <td style="text-align: right;">' . $data['interest_rate'] . '%</td>
                </tr>
                <tr>
                    <td>Interest Amount (Deducted in Advance)</td>
                    <td style="text-align: right;">₱' . number_format($data['interest_amount'], 2) . '</td>
                </tr>
                <tr style="background: #dbeafe;">
                    <td><strong>Net Disbursement Amount</strong></td>
                    <td style="text-align: right;"><strong>₱' . number_format($data['disbursement_amount'], 2) . '</strong></td>
                </tr>
                <tr>
                    <td>Payment Schedule</td>
                    <td style="text-align: right;">' . ucfirst($data['payment_frequency']) . ' - ' . $frequency_text . '</td>
                </tr>
                <tr>
                    <td><strong>Payment Amount per ' . ucfirst($data['payment_frequency']) . '</strong></td>
                    <td style="text-align: right;"><strong>₱' . number_format($payment_amount, 2) . '</strong></td>
                </tr>
                <tr>
                    <td>Disbursement Date</td>
                    <td style="text-align: right;">' . date('M j, Y', strtotime($data['disbursement_date'])) . '</td>
                </tr>
                <tr>
                    <td>Maturity Date</td>
                    <td style="text-align: right;">' . date('M j, Y', strtotime($data['due_date'])) . '</td>
                </tr>
            </table>
        </div>

        <div class="terms-box">
            <strong style="font-size: 8px;">TERMS AND CONDITIONS:</strong>
            <ol>
                <li><strong>Payment:</strong> Payments in cash or authorized channels.</li>
                <li><strong>Late Payment:</strong> Subject to penalties per company policy.</li>
                <li><strong>Early Payment:</strong> Allowed without penalty.</li>
                <li><strong>Default:</strong> May result in legal action.</li>
                <li><strong>Governing Law:</strong> Republic of the Philippines.</li>
            </ol>
            <p style="margin: 4px 0;"><strong>IMPORTANT:</strong> The BORROWER acknowledges receipt of net disbursement and understands all terms.</p>
        </div>

        <div class="signature-area">
            <div class="signature-box">
                <div style="font-size: 6px; color: #666;">BORROWER</div>
                <div style="font-weight: bold; margin: 3px 0;">' . strtoupper($data['client_name']) . '</div>
                <div style="font-size: 6px; color: #666;">Date: ________________</div>
                <div class="signature-line"></div>
                <div style="text-align: center; margin-top: 2px; font-size: 6px; color: #666;">Signature Over Printed Name</div>
            </div>
            
            <div class="signature-box right">
                <div style="font-size: 6px; color: #666;">AUTHORIZED REPRESENTATIVE</div>
                <div style="font-weight: bold; margin: 3px 0;">ROSARIO FINANCING CREDIT CORPORATION</div>
                <div style="font-size: 6px; color: #666;">Date: ________________</div>
                <div class="signature-line"></div>
                <div style="text-align: center; margin-top: 2px; font-size: 6px; color: #666;">Signature Over Printed Name</div>
            </div>
            <div style="clear: both;"></div>
        </div>

        <div class="footer">
            <p><strong>ROSARIO FINANCING CREDIT CORPORATION</strong></p>
            <p>Generated: ' . date('M j, Y h:i A') . ' | Loan ID: ' . $data['loan_id'] . ' | Application ID: ' . $data['application_id'] . '</p>
            <p>© ' . date('Y') . ' Rosario Financing Credit Corporation. All rights reserved.</p>
        </div>
    </body>
    </html>';
    
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    
    return $dompdf->output();
}

/**
 * Upload PDF to Supabase Storage
 */
function uploadToSupabaseStorage($pdf_content, $filename) {
    $supabase_url = 'https://svlvmnqkhmauqguskxfs.supabase.co';
    $supabase_key = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6InN2bHZtbnFraG1hdXFndXNreGZzIiwicm9sZSI6InNlcnZpY2Vfcm9sZSIsImlhdCI6MTc2MjU2NTU4OCwiZXhwIjoyMDc4MTQxNTg4fQ.nCf-fMkZ_Rbjm2GB2kZGnxZL5nkIVZojWfSDdo8dw8E';
    
    // Sanitize filename
    $safe_filename = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $filename);
    
    $upload_url = $supabase_url . '/storage/v1/object/documents/' . $safe_filename;
    
    $headers = [
        'Authorization: Bearer ' . $supabase_key,
        'apikey: ' . $supabase_key,
        'Content-Type: application/pdf',
        'x-upsert: true'
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $upload_url);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "PUT");
    curl_setopt($ch, CURLOPT_POSTFIELDS, $pdf_content);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($http_code >= 200 && $http_code < 300) {
        return $supabase_url . '/storage/v1/object/public/documents/' . $safe_filename;
    } else {
        error_log("Supabase upload failed. HTTP Code: $http_code, Response: $response, Error: $error");
        throw new Exception("Failed to upload to Supabase Storage");
    }
}
?>