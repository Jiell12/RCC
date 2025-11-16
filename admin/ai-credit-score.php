<?php
/**
 * AI Credit Score Analysis using Gemini
 * Rosario Community Credit - Loan Management System
 */

require_once '../config/database.php';
require_once '../config/auth.php';
require_once 'credit_score_calculator.php';

header('Content-Type: application/json');

// Check authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$db = getDB();
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['client_id'])) {
    echo json_encode(['success' => false, 'error' => 'Client ID required']);
    exit;
}

$client_id = $input['client_id'];

try {
    // Calculate traditional credit score
    $calculator = new CreditScoreCalculator($db);
    $traditional_score = $calculator->calculateCreditScore($client_id);
    
    // Get credit factors for AI analysis
    $stmt = $db->prepare("
        SELECT 
            c.client_id,
            c.first_name,
            c.last_name,
            c.credit_score,
            c.created_at,
            
            -- Payment History
            COUNT(DISTINCT ps.schedule_id) as total_scheduled_payments,
            COUNT(DISTINCT CASE WHEN ps.payment_status = 'paid' AND ps.payment_date <= ps.due_date THEN ps.schedule_id END) as on_time_payments,
            COUNT(DISTINCT CASE WHEN ps.payment_status = 'paid' AND ps.payment_date > ps.due_date THEN ps.schedule_id END) as late_payments,
            COUNT(DISTINCT CASE WHEN ps.payment_status = 'pending' AND ps.due_date < CURRENT_DATE THEN ps.schedule_id END) as missed_payments,
            
            -- Balance Metrics
            COALESCE(SUM(l.outstanding_balance), 0) as total_outstanding,
            COALESCE(SUM(l.principal_amount), 0) as total_borrowed,
            
            -- Loan Metrics
            COUNT(DISTINCT l.loan_id) as total_loans,
            COUNT(DISTINCT CASE WHEN l.loan_status = 'completed' THEN l.loan_id END) as completed_loans,
            COUNT(DISTINCT CASE WHEN l.loan_status = 'active' THEN l.loan_id END) as active_loans,
            COUNT(DISTINCT CASE WHEN l.loan_status = 'defaulted' THEN l.loan_id END) as defaulted_loans,
            
            -- Time-based metrics
            EXTRACT(YEAR FROM AGE(CURRENT_DATE, c.created_at)) as years_as_client,
            MAX(l.created_at) as last_loan_date
            
        FROM clients c
        LEFT JOIN loans l ON c.client_id = l.client_id
        LEFT JOIN payment_schedule ps ON l.loan_id = ps.loan_id
        WHERE c.client_id = ?
        GROUP BY c.client_id, c.first_name, c.last_name, c.credit_score, c.created_at
    ");
    
    $stmt->execute([$client_id]);
    $client_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$client_data) {
        throw new Exception("Client not found");
    }
    
    // Calculate key metrics
    $on_time_rate = $client_data['total_scheduled_payments'] > 0 
        ? ($client_data['on_time_payments'] / $client_data['total_scheduled_payments']) * 100 
        : 0;
    
    $completion_rate = $client_data['total_loans'] > 0 
        ? ($client_data['completed_loans'] / $client_data['total_loans']) * 100 
        : 0;
    
    $utilization_rate = $client_data['total_borrowed'] > 0 
        ? ($client_data['total_outstanding'] / $client_data['total_borrowed']) * 100 
        : 0;
    
    // Prepare data for Gemini AI
    $ai_prompt = buildAIPrompt($client_data, $traditional_score, $on_time_rate, $completion_rate, $utilization_rate);
    
    // Call Gemini API
    $gemini_response = callGeminiAPI($ai_prompt);
    
    // Parse Gemini response
    $ai_analysis = parseGeminiResponse($gemini_response);
    
    // Combine traditional and AI scores
    $final_ai_score = calculateFinalAIScore($traditional_score, $ai_analysis);
    
    // Update client with AI-enhanced score
    updateClientAIScore($db, $client_id, $final_ai_score, $ai_analysis);
    
    // Return comprehensive analysis
    echo json_encode([
        'success' => true,
        'traditional_score' => $traditional_score,
        'ai_score' => $final_ai_score,
        'client_name' => $client_data['first_name'] . ' ' . $client_data['last_name'],
        'analysis' => $ai_analysis,
        'metrics' => [
            'on_time_rate' => round($on_time_rate, 2),
            'completion_rate' => round($completion_rate, 2),
            'utilization_rate' => round($utilization_rate, 2),
            'years_as_client' => $client_data['years_as_client'],
            'total_loans' => $client_data['total_loans'],
            'active_loans' => $client_data['active_loans'],
            'defaulted_loans' => $client_data['defaulted_loans']
        ],
        'risk_level' => determineRiskLevel($final_ai_score),
        'recommendations' => $ai_analysis['recommendations'] ?? []
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

/**
 * Build prompt for Gemini AI
 */
function buildAIPrompt($client_data, $traditional_score, $on_time_rate, $completion_rate, $utilization_rate) {
    return "You are a credit analyst AI. Analyze this client's creditworthiness.

CLIENT DATA:
- Name: {$client_data['first_name']} {$client_data['last_name']}
- Years as Client: {$client_data['years_as_client']} years
- Traditional Credit Score: {$traditional_score}/900

LOAN HISTORY:
- Total Loans: {$client_data['total_loans']}
- Completed Loans: {$client_data['completed_loans']}
- Active Loans: {$client_data['active_loans']}
- Defaulted Loans: {$client_data['defaulted_loans']}
- Completion Rate: " . round($completion_rate, 2) . "%

PAYMENT BEHAVIOR:
- Total Scheduled Payments: {$client_data['total_scheduled_payments']}
- On-Time Payments: {$client_data['on_time_payments']}
- Late Payments: {$client_data['late_payments']}
- Missed Payments: {$client_data['missed_payments']}
- On-Time Rate: " . round($on_time_rate, 2) . "%

FINANCIAL METRICS:
- Total Borrowed: ₱" . number_format($client_data['total_borrowed'], 2) . "
- Outstanding Balance: ₱" . number_format($client_data['total_outstanding'], 2) . "
- Credit Utilization: " . round($utilization_rate, 2) . "%

CRITICAL: You MUST respond with ONLY a valid JSON object. Do not include any text before or after the JSON. Do not use markdown code blocks. Just pure JSON.

Required JSON format:
{
  \"ai_score\": 650,
  \"strengths\": [\"String describing strength 1\", \"String describing strength 2\"],
  \"concerns\": [\"String describing concern 1\", \"String describing concern 2\"],
  \"recommendations\": [\"Recommendation 1\", \"Recommendation 2\"],
  \"default_probability\": 25,
  \"max_loan_recommendation\": 50000,
  \"confidence_level\": 85,
  \"reasoning\": \"Brief explanation of the score\"
}

Guidelines:
- ai_score: number between 300-900
- strengths: array of 2-4 positive factors
- concerns: array of 1-3 risk factors (or empty array if none)
- recommendations: array of 2-3 specific suggestions
- default_probability: number between 0-100 (percentage)
- max_loan_recommendation: number (recommended max loan in pesos)
- confidence_level: number between 0-100 (how confident you are)
- reasoning: brief 1-2 sentence explanation

Respond with ONLY the JSON object, nothing else:";
}

/**
 * Call Gemini API with automatic model fallback
 */
function callGeminiAPI($prompt) {
    // Get API key from environment or config
    $api_key = getenv('GEMINI_API_KEY') ?: 'AIzaSyDf45OY9rRKBVciMY7ByS0we2PSiHPrUGc';
    
    // Try multiple models in order of preference (based on your available models)
    // Using the latest Gemini 2.5 and 2.0 models
    $models_to_try = [
        ['version' => 'v1', 'model' => 'gemini-2.5-flash'],      // Fastest, newest
        ['version' => 'v1', 'model' => 'gemini-2.5-pro'],        // Most capable
        ['version' => 'v1', 'model' => 'gemini-2.0-flash'],      // Fast, stable
        ['version' => 'v1beta', 'model' => 'gemini-2.5-flash'],  // Fallback to beta
        ['version' => 'v1beta', 'model' => 'gemini-2.5-pro'],    // Beta pro version
    ];
    
    $last_error = null;
    
    foreach ($models_to_try as $config) {
        $version = $config['version'];
        $model = $config['model'];
        $url = "https://generativelanguage.googleapis.com/{$version}/models/{$model}:generateContent?key={$api_key}";
        
        $data = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.4,
                'topK' => 32,
                'topP' => 1,
                'maxOutputTokens' => 2048,
                'responseMimeType' => 'application/json'
            ],
            'safetySettings' => [
                [
                    'category' => 'HARM_CATEGORY_HARASSMENT',
                    'threshold' => 'BLOCK_NONE'
                ],
                [
                    'category' => 'HARM_CATEGORY_HATE_SPEECH',
                    'threshold' => 'BLOCK_NONE'
                ],
                [
                    'category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT',
                    'threshold' => 'BLOCK_NONE'
                ],
                [
                    'category' => 'HARM_CATEGORY_DANGEROUS_CONTENT',
                    'threshold' => 'BLOCK_NONE'
                ]
            ]
        ];
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        // If curl error, try next model
        if ($curl_error) {
            $last_error = "Curl error: {$curl_error}";
            continue;
        }
        
        // If 404, model not found, try next one
        if ($http_code === 404) {
            continue;
        }
        
        // If 200, success!
        if ($http_code === 200) {
            $decoded_response = json_decode($response, true);
            
            // Validate the response is valid JSON
            if (json_last_error() !== JSON_ERROR_NONE) {
                error_log("Gemini API returned non-JSON response: " . substr($response, 0, 500));
                continue; // Try next model
            }
            
            // Check if response has expected structure
            if (!isset($decoded_response['candidates']) || empty($decoded_response['candidates'])) {
                error_log("Gemini API response missing candidates: " . substr($response, 0, 500));
                continue; // Try next model
            }
            
            // Log which model worked (optional, for debugging)
            error_log("Gemini API: Successfully used {$version}/{$model}");
            return $decoded_response;
        }
        
        // Other errors, store and try next
        $error_detail = json_decode($response, true);
        $error_message = $error_detail['error']['message'] ?? 'Unknown error';
        $last_error = "HTTP {$http_code}: {$error_message}";
    }
    
    // If we got here, all models failed
    throw new Exception("Gemini API error: All models failed. Last error: {$last_error}. Please check your API key and ensure Gemini API is enabled at https://aistudio.google.com/");
}

/**
 * Parse Gemini response
 */
function parseGeminiResponse($response) {
    try {
        // Check if response is valid
        if (empty($response) || !isset($response['candidates'])) {
            throw new Exception("Invalid response structure from Gemini API");
        }
        
        // Check for blocked content
        if (isset($response['promptFeedback']['blockReason'])) {
            throw new Exception("Content was blocked: " . $response['promptFeedback']['blockReason']);
        }
        
        // Get the text from response
        $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? '';
        
        if (empty($text)) {
            throw new Exception("Empty response from Gemini API");
        }
        
        // Clean up the text - remove markdown code blocks
        $text = trim($text);
        
        // Remove markdown json code blocks if present
        $text = preg_replace('/```json\s*/s', '', $text);
        $text = preg_replace('/```\s*/s', '', $text);
        $text = trim($text);
        
        // Try to find JSON in the text
        // Look for the first { and last }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        
        if ($start !== false && $end !== false && $end > $start) {
            $text = substr($text, $start, $end - $start + 1);
        }
        
        // Decode JSON
        $analysis = json_decode($text, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            // Log the problematic response for debugging
            error_log("Gemini JSON parse error: " . json_last_error_msg());
            error_log("Response text: " . substr($text, 0, 500));
            
            throw new Exception("Failed to parse AI response as JSON: " . json_last_error_msg());
        }
        
        // Validate required fields
        $required_fields = ['ai_score', 'strengths', 'concerns', 'recommendations'];
        foreach ($required_fields as $field) {
            if (!isset($analysis[$field])) {
                throw new Exception("Missing required field: {$field}");
            }
        }
        
        // Set defaults for optional fields
        $analysis['default_probability'] = $analysis['default_probability'] ?? 50;
        $analysis['max_loan_recommendation'] = $analysis['max_loan_recommendation'] ?? 0;
        $analysis['confidence_level'] = $analysis['confidence_level'] ?? 70;
        $analysis['reasoning'] = $analysis['reasoning'] ?? 'AI analysis completed';
        
        // Ensure arrays
        $analysis['strengths'] = is_array($analysis['strengths']) ? $analysis['strengths'] : ['Analysis completed'];
        $analysis['concerns'] = is_array($analysis['concerns']) ? $analysis['concerns'] : ['No major concerns'];
        $analysis['recommendations'] = is_array($analysis['recommendations']) ? $analysis['recommendations'] : ['Review manually'];
        
        return $analysis;
        
    } catch (Exception $e) {
        // Log the full error
        error_log("Gemini parse error: " . $e->getMessage());
        
        // Return safe default analysis
        return [
            'ai_score' => 600,
            'strengths' => ['Unable to complete full AI analysis'],
            'concerns' => ['Manual review recommended'],
            'recommendations' => ['Please review client history manually', 'Consider re-running analysis'],
            'default_probability' => 50,
            'max_loan_recommendation' => 0,
            'confidence_level' => 0,
            'reasoning' => 'AI analysis encountered an error: ' . $e->getMessage()
        ];
    }
}

/**
 * Calculate final AI-enhanced score
 */
function calculateFinalAIScore($traditional_score, $ai_analysis) {
    // Weighted average: 60% traditional, 40% AI
    $ai_score = $ai_analysis['ai_score'] ?? $traditional_score;
    $final_score = ($traditional_score * 0.6) + ($ai_score * 0.4);
    
    // Ensure within valid range
    return max(300, min(900, round($final_score)));
}

/**
 * Update client with AI score
 */
function updateClientAIScore($db, $client_id, $ai_score, $ai_analysis) {
    $stmt = $db->prepare("
        UPDATE clients 
        SET credit_score = ?,
            last_score_update = CURRENT_TIMESTAMP
        WHERE client_id = ?
    ");
    $stmt->execute([$ai_score, $client_id]);
    
    // Log in credit score history (without created_at - it auto-populates)
    $stmt = $db->prepare("
        INSERT INTO credit_score_history (
            client_id, old_score, new_score, change_amount, calculation_method
        ) 
        SELECT 
            ?,
            credit_score,
            ?,
            ? - COALESCE(credit_score, ?),
            'ai_enhanced'
        FROM clients WHERE client_id = ?
    ");
    $stmt->execute([$client_id, $ai_score, $ai_score, $ai_score, $client_id]);
}

/**
 * Determine risk level based on score
 */
function determineRiskLevel($score) {
    if ($score >= 750) return ['level' => 'Low Risk', 'color' => 'green'];
    if ($score >= 650) return ['level' => 'Medium Risk', 'color' => 'yellow'];
    if ($score >= 550) return ['level' => 'High Risk', 'color' => 'orange'];
    return ['level' => 'Very High Risk', 'color' => 'red'];
}
?>