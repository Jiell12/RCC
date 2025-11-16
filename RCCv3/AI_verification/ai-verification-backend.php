<?php
/**
 * Local ID Verification System
 * Uses image processing and local analysis scripts
 */

require_once '../config/database.php';
require_once '../config/auth.php';

class LocalIDVerification {
    private $db;
    
    public function __construct() {
        $this->db = getDB();
    }
    
    public function verifyID($client_id, $image_data) {
        try {
            // 1. Get client data
            $client_data = $this->getClientData($client_id);
            
            // 2. Save and process image locally
            $image_path = $this->saveImage($image_data);
            
            // 3. Analyze with local scripts
            $analysis = $this->analyzeLocally($image_path, $client_data['full_name']);
            
            // 4. Clean up temporary file
            unlink($image_path);
            
            return [
                'success' => true,
                'is_fake' => $analysis['is_fake'],
                'confidence' => $analysis['confidence'],
                'reasons' => $analysis['reasons'],
                'name_match' => $analysis['name_match'],
                'client_name' => $client_data['full_name'],
                'extracted_name' => $analysis['extracted_name'],
                'source' => 'local_analysis'
            ];
            
        } catch (Exception $e) {
            error_log("Local Verification Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Save base64 image to temporary file
     */
    private function saveImage($base64_image) {
        // Remove data URL prefix if present
        $base64_image = preg_replace('/^data:image\/\w+;base64,/', '', $base64_image);
        
        // Decode base64 data
        $image_data = base64_decode($base64_image);
        if ($image_data === false) {
            throw new Exception('Invalid image data');
        }
        
        // Create temporary file
        $temp_file = tempnam(sys_get_temp_dir(), 'id_verify_') . '.jpg';
        file_put_contents($temp_file, $image_data);
        
        // Verify image is valid
        if (!getimagesize($temp_file)) {
            unlink($temp_file);
            throw new Exception('Invalid image format');
        }
        
        return $temp_file;
    }
    
    /**
     * Analyze ID using local scripts and image processing
     */
    private function analyzeLocally($image_path, $client_name) {
        $results = [];
        
        // 1. Image quality analysis
        $quality_issues = $this->analyzeImageQuality($image_path);
        
        // 2. Text extraction (using Tesseract OCR if available)
        $extracted_text = $this->extractText($image_path);
        $extracted_name = $this->extractNameFromText($extracted_text, $client_name);
        
        // 3. Basic image analysis
        $image_analysis = $this->analyzeImageFeatures($image_path);
        
        // 4. Calculate name match with multiple methods
        $name_match = $this->compareNames($client_name, $extracted_name);
        
        // 5. Determine authenticity
        $analysis_result = $this->determineAuthenticity(
            $quality_issues, 
            $image_analysis, 
            $name_match,
            $extracted_text
        );
        
        return [
            'is_fake' => $analysis_result['is_fake'],
            'confidence' => $analysis_result['confidence'],
            'reasons' => $analysis_result['reasons'],
            'name_match' => $name_match,
            'extracted_name' => $extracted_name
        ];
    }
    
    /**
     * Compare names with multiple methods for accuracy
     */
    private function compareNames($client_name, $extracted_name) {
        // Normalize names
        $client_name_normalized = $this->normalizeName($client_name);
        $extracted_name_normalized = $this->normalizeName($extracted_name);
        
        // Method 1: Similar text
        similar_text($client_name_normalized, $extracted_name_normalized, $similar_percent);
        
        // Method 2: Levenshtein distance
        $levenshtein_distance = levenshtein($client_name_normalized, $extracted_name_normalized);
        $max_length = max(strlen($client_name_normalized), strlen($extracted_name_normalized));
        $levenshtein_percent = $max_length > 0 ? (1 - $levenshtein_distance / $max_length) * 100 : 0;
        
        // Method 3: Word-by-word comparison
        $client_words = explode(' ', $client_name_normalized);
        $extracted_words = explode(' ', $extracted_name_normalized);
        $matching_words = 0;
        
        foreach ($client_words as $client_word) {
            foreach ($extracted_words as $extracted_word) {
                if ($this->wordsMatch($client_word, $extracted_word)) {
                    $matching_words++;
                    break;
                }
            }
        }
        
        $word_match_percent = count($client_words) > 0 ? ($matching_words / count($client_words)) * 100 : 0;
        
        // Combined score (weighted average)
        $combined_score = ($similar_percent * 0.4) + ($levenshtein_percent * 0.3) + ($word_match_percent * 0.3);
        
        // Strict matching - require at least 85% for a match
        $is_match = $combined_score >= 85;
        
        return [
            'is_match' => $is_match,
            'match_percentage' => round($combined_score),
            'client_name' => $client_name,
            'extracted_name' => $extracted_name,
            'details' => [
                'similar_text' => round($similar_percent),
                'levenshtein' => round($levenshtein_percent),
                'word_match' => round($word_match_percent)
            ]
        ];
    }
    
    /**
     * Normalize name for comparison
     */
    private function normalizeName($name) {
        // Convert to lowercase
        $name = strtolower(trim($name));
        
        // Remove extra spaces
        $name = preg_replace('/\s+/', ' ', $name);
        
        // Remove common titles and suffixes
        $name = preg_replace('/\b(mr|mrs|ms|dr|jr|sr|ii|iii|iv)\b\.?/', '', $name);
        
        // Remove special characters but keep letters, spaces, and hyphens
        $name = preg_replace('/[^a-z\s\-]/', '', $name);
        
        return trim($name);
    }
    
    /**
     * Check if two words match (with fuzzy matching)
     */
    private function wordsMatch($word1, $word2) {
        if (empty($word1) || empty($word2)) return false;
        
        // Exact match
        if ($word1 === $word2) return true;
        
        // Similar text (at least 80% similar)
        similar_text($word1, $word2, $percent);
        if ($percent >= 80) return true;
        
        // Levenshtein distance (allow 1-2 character differences for short words)
        $distance = levenshtein($word1, $word2);
        $max_length = max(strlen($word1), strlen($word2));
        
        if ($max_length <= 3 && $distance <= 1) return true;
        if ($max_length <= 5 && $distance <= 2) return true;
        if ($max_length > 5 && $distance <= 3) return true;
        
        return false;
    }
    
    /**
     * Analyze image quality using GD library
     */
    private function analyzeImageQuality($image_path) {
        $issues = [];
        
        if (!extension_loaded('gd')) {
            return ['GD extension not available'];
        }
        
        $image_info = getimagesize($image_path);
        if (!$image_info) {
            return ['Invalid image file'];
        }
        
        $image_type = $image_info[2];
        
        // Load image based on type
        switch ($image_type) {
            case IMAGETYPE_JPEG:
                $image = imagecreatefromjpeg($image_path);
                break;
            case IMAGETYPE_PNG:
                $image = imagecreatefrompng($image_path);
                break;
            default:
                return ['Unsupported image format'];
        }
        
        if (!$image) {
            return ['Failed to process image'];
        }
        
        // Get image dimensions
        $width = imagesx($image);
        $height = imagesy($image);
        
        // Check resolution
        if ($width < 500 || $height < 300) {
            $issues[] = "Low resolution: {$width}x{$height}";
        }
        
        // Check aspect ratio (typical ID dimensions)
        $aspect_ratio = $width / $height;
        if ($aspect_ratio < 1.4 || $aspect_ratio > 1.8) {
            $issues[] = "Unusual aspect ratio: " . round($aspect_ratio, 2);
        }
        
        // Analyze brightness and contrast
        $brightness_stats = $this->analyzeBrightness($image, $width, $height);
        if ($brightness_stats['is_dark']) {
            $issues[] = "Image too dark";
        }
        if ($brightness_stats['is_washed_out']) {
            $issues[] = "Low contrast";
        }
        
        // Check for blurriness
        if ($this->isImageBlurry($image, $width, $height)) {
            $issues[] = "Image appears blurry";
        }
        
        imagedestroy($image);
        
        return $issues;
    }
    
    /**
     * Analyze image brightness and contrast
     */
    private function analyzeBrightness($image, $width, $height) {
        $sample_size = 1000;
        $samples_taken = 0;
        $total_brightness = 0;
        $brightness_values = [];
        
        // Sample random pixels for brightness analysis
        for ($i = 0; $i < $sample_size; $i++) {
            $x = rand(0, $width - 1);
            $y = rand(0, $height - 1);
            
            $rgb = imagecolorat($image, $x, $y);
            $r = ($rgb >> 16) & 0xFF;
            $g = ($rgb >> 8) & 0xFF;
            $b = $rgb & 0xFF;
            
            $brightness = ($r + $g + $b) / 3;
            $total_brightness += $brightness;
            $brightness_values[] = $brightness;
            
            $samples_taken++;
        }
        
        $average_brightness = $total_brightness / $samples_taken;
        
        // Calculate contrast (standard deviation of brightness)
        $variance = 0;
        foreach ($brightness_values as $brightness) {
            $variance += pow($brightness - $average_brightness, 2);
        }
        $std_dev = sqrt($variance / count($brightness_values));
        
        return [
            'is_dark' => $average_brightness < 85,
            'is_washed_out' => $std_dev < 30,
            'average_brightness' => $average_brightness,
            'contrast' => $std_dev
        ];
    }
    
    /**
     * Basic blur detection
     */
    private function isImageBlurry($image, $width, $height) {
        $edge_intensity = 0;
        $samples = 0;
        
        for ($x = 1; $x < $width - 1 && $samples < 500; $x += 5) {
            for ($y = 1; $y < $height - 1 && $samples < 500; $y += 5) {
                $current = imagecolorat($image, $x, $y);
                $current_brightness = $this->getBrightness($current);
                
                $right = imagecolorat($image, $x + 1, $y);
                $right_brightness = $this->getBrightness($right);
                
                $bottom = imagecolorat($image, $x, $y + 1);
                $bottom_brightness = $this->getBrightness($bottom);
                
                $edge_intensity += abs($current_brightness - $right_brightness);
                $edge_intensity += abs($current_brightness - $bottom_brightness);
                
                $samples += 2;
            }
        }
        
        $average_edge_intensity = $edge_intensity / $samples;
        return $average_edge_intensity < 10;
    }
    
    private function getBrightness($rgb) {
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;
        return ($r + $g + $b) / 3;
    }
    
    /**
     * Extract text from image using Tesseract OCR
     */
    private function extractText($image_path) {
        // Method 1: Tesseract OCR (if installed)
        if ($this->isTesseractAvailable()) {
            $temp_txt = tempnam(sys_get_temp_dir(), 'ocr_');
            $cmd = "tesseract " . escapeshellarg($image_path) . " " . escapeshellarg($temp_txt) . " -l eng 2>/dev/null";
            exec($cmd, $output, $return_code);
            
            if ($return_code === 0 && file_exists($temp_txt . '.txt')) {
                $text = file_get_contents($temp_txt . '.txt');
                unlink($temp_txt . '.txt');
                return $text;
            }
        }
        
        return "OCR_NOT_AVAILABLE";
    }
    
    /**
     * Check if Tesseract OCR is available
     */
    private function isTesseractAvailable() {
        exec("which tesseract", $output, $return_code);
        return $return_code === 0;
    }
    
    /**
     * Extract name from OCR text with improved logic
     */
    private function extractNameFromText($text, $client_name) {
        if ($text === "OCR_NOT_AVAILABLE" || empty(trim($text))) {
            return "NAME_NOT_EXTRACTED";
        }
        
        $lines = explode("\n", $text);
        $potential_names = [];
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Look for lines that resemble names (2-4 words, mostly letters, may include hyphens, apostrophes)
            if (preg_match('/^[A-Za-z\-\'\.]{2,}(?:\s+[A-Za-z\-\'\.]{2,}){1,3}$/', $line)) {
                // Check if it has at least 2 words and reasonable length
                $words = explode(' ', $line);
                if (count($words) >= 2 && count($words) <= 4 && strlen($line) >= 4) {
                    $potential_names[] = $line;
                }
            }
        }
        
        // If we found potential names, return the longest one (usually the full name)
        if (!empty($potential_names)) {
            usort($potential_names, function($a, $b) {
                return strlen($b) - strlen($a);
            });
            return $potential_names[0];
        }
        
        return "NAME_NOT_EXTRACTED";
    }
    
    /**
     * Analyze basic image features
     */
    private function analyzeImageFeatures($image_path) {
        $features = [];
        
        $image_info = getimagesize($image_path);
        $features['dimensions'] = $image_info[0] . 'x' . $image_info[1];
        $features['file_size'] = filesize($image_path);
        
        return $features;
    }
    
    /**
     * Determine authenticity based on all analyses
     */
    private function determineAuthenticity($quality_issues, $image_analysis, $name_match, $extracted_text) {
        $is_fake = false;
        $confidence = 50; // Start with neutral confidence
        $reasons = [];
        
        // Evaluate quality issues
        $issue_count = count($quality_issues);
        if ($issue_count > 2) {
            $is_fake = true;
            $confidence -= ($issue_count * 10);
            $reasons = array_merge($reasons, array_slice($quality_issues, 0, 3));
        } elseif ($issue_count > 0) {
            $confidence -= ($issue_count * 5);
            $reasons = array_merge($reasons, array_slice($quality_issues, 0, 2));
        } else {
            $confidence += 10;
            $reasons[] = "Good image quality";
        }
        
        // Evaluate name match - STRICT CHECK
        if (!$name_match['is_match']) {
            $is_fake = true;
            $confidence -= 30;
            $reasons[] = "Name doesn't match client records ({$name_match['match_percentage']}% match)";
        } else {
            $confidence += 20;
            $reasons[] = "Name verified ({$name_match['match_percentage']}% match)";
        }
        
        // Evaluate text extraction
        if ($extracted_text !== "OCR_NOT_AVAILABLE" && strlen($extracted_text) > 50) {
            $confidence += 10;
            $reasons[] = "Text successfully extracted";
        } else {
            $confidence -= 15;
            $reasons[] = "Limited or no text extraction";
        }
        
        // Add image info
        $reasons[] = "Image dimensions: {$image_analysis['dimensions']}";
        
        // Ensure confidence bounds
        $confidence = max(0, min(100, $confidence));
        
        return [
            'is_fake' => $is_fake,
            'confidence' => $confidence,
            'reasons' => array_slice($reasons, 0, 6)
        ];
    }
    
    private function getClientData($client_id) {
        $stmt = $this->db->prepare("
            SELECT first_name, middle_name, last_name,
                   CONCAT(first_name, ' ', COALESCE(middle_name, ''), ' ', last_name) as full_name
            FROM clients WHERE client_id = ?
        ");
        $stmt->execute([$client_id]);
        $client = $stmt->fetch();
        
        if (!$client) {
            throw new Exception('Client not found');
        }
        
        return $client;
    }
}

// Handle API request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdmin();
    
    header('Content-Type: application/json');
    
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['client_id']) || !isset($input['image_data'])) {
            throw new Exception('Missing client_id or image_data');
        }
        
        $verifier = new LocalIDVerification();
        $result = $verifier->verifyID($input['client_id'], $input['image_data']);
        
        echo json_encode($result);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
    exit;
}
?>