<?php
/**
 * Client Email Notification Handler
 * Sends welcome email to newly created clients using PHPMailer
 * Loan Management System - Rosario, Batangas
 */

require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Get configured PHPMailer instance
 * 
 * @return PHPMailer
 */
function getMailer() {
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com'; // Change to your SMTP host
        $mail->SMTPAuth   = true;
        $mail->Username   = 'johnloydpatuts@gmail.com'; // Change to your email
        $mail->Password   = 'qvjbulrhxaugroaw'; // Change to your app password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        
        // Default sender
        $mail->setFrom('johnloydpatuts@gmail.com', 'Rosario Financing Credit Corp.');
        
        // Character set
        $mail->CharSet = 'UTF-8';
        
    } catch (Exception $e) {
        error_log("Mailer configuration error: {$mail->ErrorInfo}");
    }
    
    return $mail;
}

/**
 * Send welcome email to new client
 * 
 * @param string $email Client email address
 * @param string $first_name Client first name
 * @param string $last_name Client last name
 * @param string $username Client username
 * @param string $password Client password (plain text)
 * @return array ['success' => bool, 'message' => string]
 */
function sendClientWelcomeEmail($email, $first_name, $last_name, $username, $password) {
    if (empty($email)) {
        return ['success' => false, 'message' => 'No email address provided'];
    }
    
    try {
        $mail = getMailer();
        
        // Recipients
        $mail->addAddress($email, $first_name . ' ' . $last_name);
        $mail->addReplyTo('support@rosariocredit.com', 'RCC Support');
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Welcome to Rosario Credit Corporation - Account Created';
        
        // Email body
        $mail->Body = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
                body { 
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                    line-height: 1.6; 
                    color: #333;
                    margin: 0;
                    padding: 0;
                    background-color: #f3f4f6;
                }
                .container { 
                    max-width: 600px; 
                    margin: 0 auto; 
                    background-color: #ffffff;
                }
                .header { 
                    background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%); 
                    color: white; 
                    padding: 40px 30px; 
                    text-align: center;
                }
                .header h1 {
                    margin: 0;
                    font-size: 32px;
                    font-weight: 700;
                }
                .header p {
                    margin: 10px 0 0 0;
                    opacity: 0.95;
                    font-size: 16px;
                }
                .content { 
                    padding: 40px 30px;
                }
                .content h2 {
                    color: #1f2937;
                    margin-top: 0;
                    font-size: 24px;
                }
                .credentials { 
                    background: #f9fafb; 
                    padding: 25px; 
                    border-radius: 8px; 
                    margin: 25px 0; 
                    border-left: 4px solid #3b82f6;
                }
                .credentials h3 {
                    margin-top: 0;
                    color: #1f2937;
                    font-size: 18px;
                }
                .credential-item { 
                    margin: 15px 0;
                    padding: 10px 0;
                }
                .credential-label { 
                    font-weight: 600; 
                    color: #4b5563;
                    font-size: 14px;
                    text-transform: uppercase;
                    letter-spacing: 0.5px;
                }
                .credential-value { 
                    color: #1e40af; 
                    font-size: 18px; 
                    font-weight: 600;
                    margin-top: 5px;
                    font-family: "Courier New", monospace;
                }
                .warning { 
                    background: #fef3c7; 
                    border-left: 4px solid #f59e0b; 
                    padding: 20px; 
                    margin: 25px 0; 
                    border-radius: 4px;
                }
                .warning strong {
                    color: #92400e;
                    display: block;
                    margin-bottom: 8px;
                }
                .info-box {
                    background: #eff6ff;
                    border-left: 4px solid #3b82f6;
                    padding: 20px;
                    margin: 25px 0;
                    border-radius: 4px;
                }
                .info-box strong {
                    color: #1e40af;
                    display: block;
                    margin-bottom: 10px;
                    font-size: 16px;
                }
                .info-box ul {
                    margin: 10px 0;
                    padding-left: 20px;
                }
                .info-box li {
                    margin: 8px 0;
                    color: #1f2937;
                }
                .button { 
                    display: inline-block; 
                    padding: 14px 32px; 
                    background: #3b82f6; 
                    color: white !important; 
                    text-decoration: none; 
                    border-radius: 8px; 
                    margin: 25px 0;
                    font-weight: 600;
                    text-align: center;
                }
                .footer { 
                    background: #f9fafb; 
                    padding: 30px; 
                    text-align: center; 
                    color: #6b7280; 
                    font-size: 13px;
                    border-top: 1px solid #e5e7eb;
                }
                .footer strong {
                    color: #1f2937;
                    display: block;
                    margin-bottom: 5px;
                }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>Welcome to RCC</h1>
                    <p>Rosario Credit Corporation</p>
                </div>
                
                <div class="content">
                    <h2>Hello ' . htmlspecialchars($first_name) . ' ' . htmlspecialchars($last_name) . ',</h2>
                    
                    <p>Your account has been successfully created at Rosario Credit Corporation. We are pleased to have you as our valued client and look forward to serving your financial needs.</p>
                    
                    <div class="credentials">
                        <h3>🔐 Your Login Credentials</h3>
                        <div class="credential-item">
                            <div class="credential-label">Username</div>
                            <div class="credential-value">' . htmlspecialchars($username) . '</div>
                        </div>
                        <div class="credential-item">
                            <div class="credential-label">Password</div>
                            <div class="credential-value">' . htmlspecialchars($password) . '</div>
                        </div>
                    </div>
                    
                    <div class="warning">
                        <strong>⚠️ Security Reminder</strong>
                        For your security, please change your password after your first login. Keep your login credentials secure and do not share them with anyone.
                    </div>
                    
                    <div class="info-box">
                        <strong>📋 What\'s Next?</strong>
                        <ul>
                            <li>Log in to your account using the credentials above</li>
                            <li>Complete your profile information if needed</li>
                            <li>Apply for loans and track your applications</li>
                            <li>View your payment history and upcoming dues</li>
                            <li>Update your personal information anytime</li>
                        </ul>
                    </div>
                    
                    <p style="margin-top: 30px;">If you have any questions or need assistance, please don\'t hesitate to contact our support team.</p>
                    
                    <p style="margin-top: 30px; color: #6b7280;">
                        Best regards,<br>
                        <strong style="color: #1f2937;">Rosario Credit Corporation Team</strong>
                    </p>
                </div>
                
                <div class="footer">
                    <strong>Rosario Credit Corporation</strong>
                    Rosario, Batangas 4106, Philippines<br>
                    Email: support@rosariocredit.com<br>
                    <br>
                    <small>This is an automated message, please do not reply to this email.</small>
                </div>
            </div>
        </body>
        </html>
        ';
        
        // Plain text alternative
        $mail->AltBody = "Welcome to Rosario Credit Corporation\n\n"
                       . "Hello {$first_name} {$last_name},\n\n"
                       . "Your account has been successfully created.\n\n"
                       . "Login Credentials:\n"
                       . "Username: {$username}\n"
                       . "Password: {$password}\n\n"
                       . "Please change your password after your first login.\n\n"
                       . "Best regards,\nRosario Credit Corporation Team";
        
        $mail->send();
        return ['success' => true, 'message' => 'Welcome email sent successfully'];
        
    } catch (Exception $e) {
        error_log("Email sending failed: {$mail->ErrorInfo}");
        return ['success' => false, 'message' => "Failed to send welcome email: {$mail->ErrorInfo}"];
    }
}

/**
 * Send email notification to admin about new client
 * 
 * @param string $admin_email Admin email address
 * @param string $client_name Client full name
 * @param string $client_email Client email
 * @param string $username Client username
 * @return array ['success' => bool, 'message' => string]
 */
function sendAdminNotification($admin_email, $client_name, $client_email, $username) {
    if (empty($admin_email)) {
        return ['success' => false, 'message' => 'No admin email provided'];
    }
    
    try {
        $mail = getMailer();
        
        $mail->addAddress($admin_email);
        $mail->isHTML(true);
        $mail->Subject = 'New Client Registration - ' . $client_name;
        
        $mail->Body = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #1e3a8a; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
                .content { background: #ffffff; padding: 30px; border: 1px solid #e5e7eb; border-top: none; }
                .info-row { margin: 15px 0; padding: 10px 0; border-bottom: 1px solid #f3f4f6; }
                .label { font-weight: 600; color: #4b5563; }
                .value { color: #1f2937; margin-top: 5px; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h2 style="margin: 0;">New Client Registration</h2>
                </div>
                <div class="content">
                    <p>A new client has been successfully registered in the system.</p>
                    
                    <div class="info-row">
                        <div class="label">Client Name:</div>
                        <div class="value">' . htmlspecialchars($client_name) . '</div>
                    </div>
                    
                    <div class="info-row">
                        <div class="label">Username:</div>
                        <div class="value">' . htmlspecialchars($username) . '</div>
                    </div>
                    
                    <div class="info-row">
                        <div class="label">Email Address:</div>
                        <div class="value">' . htmlspecialchars($client_email) . '</div>
                    </div>
                    
                    <div class="info-row">
                        <div class="label">Registration Date:</div>
                        <div class="value">' . date('F d, Y h:i A') . '</div>
                    </div>
                    
                    <p style="margin-top: 30px; color: #6b7280; font-size: 14px;">
                        This is an automated notification from the RCC Loan Management System.
                    </p>
                </div>
            </div>
        </body>
        </html>
        ';
        
        $mail->AltBody = "New Client Registration\n\n"
                       . "Client Name: {$client_name}\n"
                       . "Username: {$username}\n"
                       . "Email: {$client_email}\n"
                       . "Registration Date: " . date('F d, Y h:i A');
        
        $mail->send();
        return ['success' => true, 'message' => 'Admin notification sent'];
        
    } catch (Exception $e) {
        error_log("Admin notification failed: {$mail->ErrorInfo}");
        return ['success' => false, 'message' => "Failed to send admin notification"];
    }
}
?>