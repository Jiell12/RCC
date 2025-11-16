<?php
/**
 * List Available Gemini Models
 * This will show you exactly which models your API key can access
 */

// PUT YOUR API KEY HERE
$api_key = 'AIzaSyDf45OY9rRKBVciMY7ByS0we2PSiHPrUGc';

echo "=== Discovering Available Gemini Models ===\n\n";

// Check API key
if ($api_key === 'YOUR_GEMINI_API_KEY_HERE') {
    echo "❌ ERROR: Please set your API key in line 8\n";
    exit(1);
}

// Try both v1 and v1beta
$api_versions = ['v1', 'v1beta'];

foreach ($api_versions as $version) {
    echo "Checking API {$version}...\n";
    $url = "https://generativelanguage.googleapis.com/{$version}/models?key={$api_key}";
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200) {
        $data = json_decode($response, true);
        
        if (isset($data['models']) && count($data['models']) > 0) {
            echo "✓ Found " . count($data['models']) . " models in {$version}:\n\n";
            
            foreach ($data['models'] as $model) {
                $name = $model['name'];
                $displayName = $model['displayName'] ?? 'N/A';
                $supportedMethods = $model['supportedGenerationMethods'] ?? [];
                
                echo "  Model: {$name}\n";
                echo "  Display Name: {$displayName}\n";
                echo "  Methods: " . implode(', ', $supportedMethods) . "\n";
                
                // Check if it supports generateContent
                if (in_array('generateContent', $supportedMethods)) {
                    echo "  ✓ SUPPORTS generateContent - YOU CAN USE THIS!\n";
                    
                    // Extract model ID from name (e.g., "models/gemini-pro" -> "gemini-pro")
                    $modelId = str_replace('models/', '', $name);
                    echo "  \n";
                    echo "  📋 USE THIS IN YOUR CODE:\n";
                    echo "  \$url = \"https://generativelanguage.googleapis.com/{$version}/models/{$modelId}:generateContent?key={\$api_key}\";\n";
                    echo "  \n";
                }
                echo "  ---\n";
            }
        } else {
            echo "❌ No models found in {$version}\n";
        }
    } else {
        echo "❌ Failed to list models in {$version} (HTTP {$http_code})\n";
        $error = json_decode($response, true);
        if (isset($error['error']['message'])) {
            echo "   Error: " . $error['error']['message'] . "\n";
        }
    }
    echo "\n";
}

echo "=== Discovery Complete ===\n";
?>