<?php
/**
 * Email Functions for Loan Management System
 * Using PHPMailer for reliable email delivery
 * Rosario, Batangas
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Uncomment this line after installing PHPMailer with composer
require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Send email using PHPMailer
 */
function sendEmail($to, $subject, $message, $headers = '') {
    $mail = new PHPMailer(true);
    
    try {
        // Server settings - matching your working config
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'johnloydpatuts@gmail.com';
        $mail->Password   = 'qvjbulrhxaugroaw';  // Remove spaces from app password
        $mail->SMTPSecure = 'tls';  // Use 'tls' instead of PHPMailer::ENCRYPTION_STARTTLS
        $mail->Port       = 587;
        
        // Recipients
        $mail->setFrom('johnloydpatuts@gmail.com', 'Rosario Financing Credit Corp.');
        $mail->addAddress($to);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message;
        $mail->AltBody = strip_tags($message);
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Email Error: {$mail->ErrorInfo}");
        return false;
    }
}

/**
 * Get email template wrapper
 */
function getEmailTemplate($title, $content) {
    return '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
            body { 
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
                line-height: 1.6; 
                color: #1f2937;
                margin: 0;
                padding: 0;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            }
            .container { 
                max-width: 600px; 
                margin: 40px auto; 
                background: white;
                border-radius: 20px;
                overflow: hidden;
                box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            }
            .header { 
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
                color: white; 
                padding: 40px 30px; 
                text-align: center;
            }
            .logo {
                width: 80px;
                height: 80px;
                background: white;
                border-radius: 50%;
                margin: 0 auto 20px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 24px;
                font-weight: bold;
                color: #667eea;
            }
            .content { 
                background: #ffffff; 
                padding: 40px 30px;
            }
            .footer { 
                background: #f9fafb; 
                padding: 20px 30px; 
                text-align: center; 
                font-size: 12px; 
                color: #6b7280;
                border-top: 1px solid #e5e7eb;
            }
            .button { 
                display: inline-block; 
                padding: 15px 30px; 
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
                color: white !important; 
                text-decoration: none; 
                border-radius: 12px;
                font-weight: 600;
                margin: 20px 0;
                box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
            }
            .info-box { 
                background: #f0f9ff; 
                border-left: 4px solid #3B82F6; 
                padding: 15px; 
                margin: 20px 0;
                border-radius: 8px;
            }
            .success-box { 
                background: #f0fdf4; 
                border-left: 4px solid #10b981; 
                padding: 15px; 
                margin: 20px 0;
                border-radius: 8px;
            }
            .warning-box { 
                background: #fef3c7; 
                border-left: 4px solid #f59e0b; 
                padding: 15px; 
                margin: 20px 0;
                border-radius: 8px;
            }
            .danger-box { 
                background: #fef2f2; 
                border-left: 4px solid #ef4444; 
                padding: 15px; 
                margin: 20px 0;
                border-radius: 8px;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin: 20px 0;
                background: #f9fafb;
                border-radius: 12px;
                overflow: hidden;
            }
            table td { 
                padding: 15px; 
                border-bottom: 1px solid #e5e7eb;
            }
            table tr:last-child td {
                border-bottom: none;
            }
            table td:first-child { 
                font-weight: 600; 
                width: 40%;
                color: #6b7280;
            }
            table td:last-child {
                color: #1f2937;
            }
            h1, h2, h3 {
                color: #1f2937;
                margin-top: 0;
            }
            .header h1 {
                color: white;
                margin: 0;
                font-size: 28px;
                font-weight: 600;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <div class="logo">RCC</div>
                <h1>' . $title . '</h1>
            </div>
            <div class="content">
                ' . $content . '
            </div>
            <div class="footer">
                <p><strong>Rosario Financing Credit Corp.</strong></p>
                <p>Rosario, Batangas, Philippines</p>
                <p style="margin-top: 10px; color: #9ca3af;">This is an automated message. Please do not reply to this email.</p>
            </div>
        </div>
    </body>
    </html>
    ';
}

/**
 * Send application approved email
 */
function sendApplicationApprovedEmail($clientEmail, $clientName, $applicationId, $loanAmount, $interestRate, $totalAmount, $paymentFrequency, $term) {
    $subject = "Loan Application Approved - Application #" . $applicationId;
    
    $content = '
        <p>Dear ' . htmlspecialchars($clientName) . ',</p>
        
        <div class="success-box">
            <h2 style="margin-top: 0; color: #059669;">🎉 Congratulations! Your loan application has been approved!</h2>
        </div>
        
        <p>We are pleased to inform you that your loan application has been approved. Below are the details of your approved loan:</p>
        
        <table>
            <tr>
                <td>Application Number:</td>
                <td>#' . $applicationId . '</td>
            </tr>
            <tr>
                <td>Loan Amount:</td>
                <td><strong>₱' . number_format($loanAmount, 2) . '</strong></td>
            </tr>
            <tr>
                <td>Interest Rate:</td>
                <td>' . $interestRate . '%</td>
            </tr>
            <tr>
                <td>Total Amount to Repay:</td>
                <td><strong>₱' . number_format($totalAmount, 2) . '</strong></td>
            </tr>
            <tr>
                <td>Payment Frequency:</td>
                <td>' . ucfirst($paymentFrequency) . '</td>
            </tr>
            <tr>
                <td>Loan Term:</td>
                <td>' . $term . '</td>
            </tr>
        </table>
        
        <div class="info-box">
            <h3 style="margin-top: 0;">Next Steps:</h3>
            <ol>
                <li>Visit our office to complete the loan documentation</li>
                <li>Bring a valid ID and proof of address</li>
                <li>Sign the loan agreement</li>
                <li>Receive your loan disbursement</li>
            </ol>
        </div>
        
        <p>Please visit our office during business hours to proceed with your loan. If you have any questions, feel free to contact us.</p>
        
        <p>Thank you for choosing Rosario Lending!</p>
        
        <p>Best regards,<br><strong>Rosario Lending Team</strong></p>
    ';
    
    $html = getEmailTemplate("Loan Application Approved", $content);
    
    return sendEmail($clientEmail, $subject, $html);
}

/**
 * Send application rejected email
 */
function sendApplicationRejectedEmail($clientEmail, $clientName, $applicationId, $rejectionReason) {
    $subject = "Loan Application Update - Application #" . $applicationId;
    
    $content = '
        <p>Dear ' . htmlspecialchars($clientName) . ',</p>
        
        <p>Thank you for your interest in obtaining a loan from Rosario Lending. After careful review of your application #' . $applicationId . ', we regret to inform you that we are unable to approve your loan application at this time.</p>
        
        <div class="danger-box">
            <h3 style="margin-top: 0;">Reason for Rejection:</h3>
            <p style="margin: 0;">' . htmlspecialchars($rejectionReason) . '</p>
        </div>
        
        <div class="info-box">
            <h3 style="margin-top: 0;">What can you do?</h3>
            <ul>
                <li>Review and improve the factors that led to this decision</li>
                <li>You may reapply after addressing the concerns mentioned above</li>
                <li>Contact our office for more information about eligibility requirements</li>
                <li>Consider alternative loan products that may better suit your situation</li>
            </ul>
        </div>
        
        <p>We understand this may be disappointing news. If you have any questions or would like to discuss your application, please feel free to visit our office or contact us.</p>
        
        <p>Thank you for considering Rosario Lending.</p>
        
        <p>Best regards,<br><strong>Rosario Lending Team</strong></p>
    ';
    
    $html = getEmailTemplate("Loan Application Update", $content);
    
    return sendEmail($clientEmail, $subject, $html);
}

/**
 * Send payment received email
 */
function sendPaymentReceivedEmail($clientEmail, $clientName, $paymentAmount, $receiptNumber, $loanId, $remainingBalance) {
    $subject = "Payment Received - Receipt #" . $receiptNumber;
    
    $content = '
        <p>Dear ' . htmlspecialchars($clientName) . ',</p>
        
        <div class="success-box">
            <h2 style="margin-top: 0; color: #059669;">Payment Received Successfully!</h2>
        </div>
        
        <p>We have successfully received your payment. Thank you for your timely payment!</p>
        
        <table>
            <tr>
                <td>Receipt Number:</td>
                <td><strong>#' . $receiptNumber . '</strong></td>
            </tr>
            <tr>
                <td>Loan Number:</td>
                <td>#' . $loanId . '</td>
            </tr>
            <tr>
                <td>Payment Amount:</td>
                <td><strong>₱' . number_format($paymentAmount, 2) . '</strong></td>
            </tr>
            <tr>
                <td>Remaining Balance:</td>
                <td><strong>₱' . number_format($remainingBalance, 2) . '</strong></td>
            </tr>
            <tr>
                <td>Payment Date:</td>
                <td>' . date('F d, Y') . '</td>
            </tr>
        </table>
        
        ' . ($remainingBalance > 0 ? '
        <div class="info-box">
            <p style="margin: 0;"><strong>Note:</strong> Your remaining balance is ₱' . number_format($remainingBalance, 2) . '. Please continue making timely payments to maintain a good credit standing.</p>
        </div>
        ' : '
        <div class="success-box">
            <h3 style="margin-top: 0; color: #059669;">🎊 Congratulations!</h3>
            <p style="margin: 0;">You have fully paid your loan. Thank you for your business!</p>
        </div>
        ') . '
        
        <p>Please keep this receipt for your records. If you have any questions about your payment, please contact our office.</p>
        
        <p>Thank you for choosing Rosario Lending!</p>
        
        <p>Best regards,<br><strong>Rosario Lending Team</strong></p>
    ';
    
    $html = getEmailTemplate("Payment Confirmation", $content);
    
    return sendEmail($clientEmail, $subject, $html);
}

/**
 * Send payment reminder email
 */
function sendPaymentReminderEmail($clientEmail, $clientName, $loanId, $dueDate, $amountDue) {
    $subject = "Payment Reminder - Loan #" . $loanId;
    
    $daysUntilDue = ceil((strtotime($dueDate) - time()) / (60 * 60 * 24));
    
    if ($daysUntilDue < 0) {
        $dueDateText = '<strong style="color: #dc2626;">OVERDUE by ' . abs($daysUntilDue) . ' day(s)</strong>';
        $boxClass = 'danger-box';
    } elseif ($daysUntilDue == 0) {
        $dueDateText = '<strong style="color: #f59e0b;">DUE TODAY</strong>';
        $boxClass = 'warning-box';
    } else {
        $dueDateText = 'Due in <strong>' . $daysUntilDue . ' day(s)</strong>';
        $boxClass = 'info-box';
    }
    
    $content = '
        <p>Dear ' . htmlspecialchars($clientName) . ',</p>
        
        <p>This is a friendly reminder about your upcoming loan payment.</p>
        
        <div class="' . $boxClass . '">
            <h3 style="margin-top: 0;">Payment Due</h3>
            <p style="margin: 0;">' . $dueDateText . '</p>
        </div>
        
        <table>
            <tr>
                <td>Loan Number:</td>
                <td>#' . $loanId . '</td>
            </tr>
            <tr>
                <td>Due Date:</td>
                <td><strong>' . date('F d, Y', strtotime($dueDate)) . '</strong></td>
            </tr>
            <tr>
                <td>Amount Due:</td>
                <td><strong>₱' . number_format($amountDue, 2) . '</strong></td>
            </tr>
        </table>
        
        <div class="info-box">
            <h3 style="margin-top: 0;">Payment Options:</h3>
            <ul>
                <li>Visit our office during business hours</li>
                <li>Bank deposit/transfer to our account</li>
                <li>Authorized payment centers</li>
            </ul>
        </div>
        
        <p>Please ensure timely payment to avoid late fees and maintain your good credit standing. If you have already made this payment, please disregard this reminder.</p>
        
        <p>If you are experiencing difficulty making this payment, please contact us immediately to discuss possible arrangements.</p>
        
        <p>Thank you for your cooperation!</p>
        
        <p>Best regards,<br><strong>Rosario Lending Team</strong></p>
    ';
    
    $html = getEmailTemplate("Payment Reminder", $content);
    
    return sendEmail($clientEmail, $subject, $html);
}

/**
 * Send loan disbursed email
 */
function sendLoanDisbursedEmail($clientEmail, $clientName, $loanId, $amount) {
    $subject = "Loan Disbursed - Loan #" . $loanId;
    
    $content = '
        <p>Dear ' . htmlspecialchars($clientName) . ',</p>
        
        <div class="success-box">
            <h2 style="margin-top: 0; color: #059669;">Your Loan Has Been Disbursed!</h2>
        </div>
        
        <p>We are pleased to inform you that your loan has been successfully disbursed.</p>
        
        <table>
            <tr>
                <td>Loan Number:</td>
                <td><strong>#' . $loanId . '</strong></td>
            </tr>
            <tr>
                <td>Disbursed Amount:</td>
                <td><strong>₱' . number_format($amount, 2) . '</strong></td>
            </tr>
            <tr>
                <td>Disbursement Date:</td>
                <td>' . date('F d, Y') . '</td>
            </tr>
        </table>
        
        <div class="info-box">
            <h3 style="margin-top: 0;">Important Reminders:</h3>
            <ul>
                <li>Your first payment is due as per your payment schedule</li>
                <li>Make sure to pay on time to avoid penalties</li>
                <li>You can check your payment schedule anytime by visiting our office</li>
                <li>Keep all payment receipts for your records</li>
            </ul>
        </div>
        
        <p>Thank you for choosing Rosario Lending. We look forward to serving you!</p>
        
        <p>Best regards,<br><strong>Rosario Lending Team</strong></p>
    ';
    
    $html = getEmailTemplate("Loan Disbursed", $content);
    
    return sendEmail($clientEmail, $subject, $html);
}
function sendDisbursementEmail($clientEmail, $clientName, $applicationId, $loanId, $principal, $interestRate, $disbursementAmount, $totalRepayment, $paymentFrequency, $term) {
    $subject = "Loan Disbursed - Loan #" . $loanId;
    
    $frequencyText = $paymentFrequency === 'daily' ? 'days' : 'months';
    $interestDeducted = $principal - $disbursementAmount;
    
    $content = '
        <p>Dear ' . htmlspecialchars($clientName) . ',</p>
        
        <div class="success-box">
            <h2 style="margin-top: 0; color: #059669;">Your Loan Has Been Disbursed!</h2>
            <p style="margin: 10px 0 0 0; font-size: 18px;">Amount Disbursed: <strong>₱' . number_format($disbursementAmount, 2) . '</strong></p>
        </div>
        
        <p>We are pleased to inform you that your loan has been successfully disbursed. The interest has been deducted upfront as per our agreement.</p>
        
        <table>
            <tr>
                <td>Application Number:</td>
                <td><strong>#' . $applicationId . '</strong></td>
            </tr>
            <tr>
                <td>Loan Number:</td>
                <td><strong>#' . $loanId . '</strong></td>
            </tr>
            <tr>
                <td>Principal Amount:</td>
                <td>₱' . number_format($principal, 2) . '</td>
            </tr>
            <tr>
                <td>Interest Rate:</td>
                <td>' . $interestRate . '%</td>
            </tr>
            <tr>
                <td>Interest Deducted:</td>
                <td>₱' . number_format($interestDeducted, 2) . '</td>
            </tr>
            <tr>
                <td>Amount Disbursed:</td>
                <td><strong class="amount">₱' . number_format($disbursementAmount, 2) . '</strong></td>
            </tr>
            <tr>
                <td>Payment Frequency:</td>
                <td>' . ucfirst($paymentFrequency) . '</td>
            </tr>
            <tr>
                <td>Loan Term:</td>
                <td>' . $term . ' ' . $frequencyText . '</td>
            </tr>
            <tr>
                <td>Disbursement Date:</td>
                <td>' . date('F d, Y') . '</td>
            </tr>
        </table>
        
        <div class="info-box">
            <h3 style="margin-top: 0;">Payment Information:</h3>
            <p style="margin: 0;"><strong>Important:</strong> Since interest was deducted upfront, you will only repay the principal amount of <strong>₱' . number_format($principal, 2) . '</strong> over ' . $term . ' ' . $frequencyText . '.</p>
        </div>
        
        <div class="info-box">
            <h3 style="margin-top: 0;">Next Steps:</h3>
            <ul>
                <li>Your first payment is due as per your payment schedule</li>
                <li>Make sure to pay on time to maintain good credit standing</li>
                <li>You can check your payment schedule anytime by visiting our office</li>
                <li>Keep all payment receipts for your records</li>
            </ul>
        </div>
        
        <p>If you have any questions about your payment schedule or loan terms, please don\'t hesitate to contact our office.</p>
        
        <p>Thank you for choosing Rosario Lending. We look forward to serving you!</p>
        
        <p>Best regards,<br><strong>Rosario Lending Team</strong></p>
    ';
    
    $html = getEmailTemplate("Loan Disbursed", $content);
    
    return sendEmail($clientEmail, $subject, $html);
}

?>