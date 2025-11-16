<?php
/**
 * Credit Score Calculator Class
 * AI/ML-Based Credit Scoring System
 * Rosario Community Credit - Loan Management System
 */

class CreditScoreCalculator {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    /**
     * Main function to calculate credit score for a client
     */
    public function calculateCreditScore($client_id) {
        // Gather all credit factors
        $factors = $this->getCreditFactors($client_id);
        
        if (!$factors) {
            throw new Exception("Unable to gather credit factors for client");
        }
        
        // Calculate each component (out of their weighted values)
        $payment_history = $this->calculatePaymentHistory($factors);      // Out of 40
        $balance_ratio = $this->calculateBalanceRatio($factors);          // Out of 25
        $completion_rate = $this->calculateCompletionRate($factors);      // Out of 15
        $consistency = $this->calculateConsistency($factors);             // Out of 10
        $credit_mix = $this->calculateCreditMix($factors);                // Out of 5
        $recent_behavior = $this->calculateRecentBehavior($client_id);    // Out of 5
        
        // Base score (out of 100)
        $base_score = $payment_history + $balance_ratio + $completion_rate + 
                      $consistency + $credit_mix + $recent_behavior;
        
        // Convert to 300-900 scale
        $scaled_score = 300 + ($base_score * 6);
        
        // Apply bonuses and penalties
        $bonuses = $this->calculateBonuses($factors);
        $penalties = $this->calculatePenalties($factors);
        
        $final_score = $scaled_score + $bonuses - $penalties;
        
        // Ensure within range
        $final_score = max(300, min(900, round($final_score)));
        
        // Update client credit score and log history
        $this->updateClientScore($client_id, $final_score, [
            'payment_history' => round($payment_history, 2),
            'balance_ratio' => round($balance_ratio, 2),
            'completion_rate' => round($completion_rate, 2),
            'consistency' => round($consistency, 2),
            'credit_mix' => round($credit_mix, 2),
            'recent_behavior' => round($recent_behavior, 2),
            'bonuses' => $bonuses,
            'penalties' => $penalties
        ]);
        
        return $final_score;
    }
    
    /**
     * Gather all credit factors for a client
     */
    private function getCreditFactors($client_id) {
        $stmt = $this->db->prepare("
            SELECT 
                c.client_id,
                c.created_at,
                
                -- Payment Schedule Stats
                COUNT(DISTINCT ps.schedule_id) as total_scheduled_payments,
                COUNT(DISTINCT CASE 
                    WHEN ps.payment_status = 'paid' AND ps.payment_date <= ps.due_date 
                    THEN ps.schedule_id 
                END) as on_time_payments,
                COUNT(DISTINCT CASE 
                    WHEN ps.payment_status = 'paid' AND ps.payment_date > ps.due_date 
                    AND (ps.payment_date - ps.due_date) BETWEEN 1 AND 7 
                    THEN ps.schedule_id 
                END) as late_1_7,
                COUNT(DISTINCT CASE 
                    WHEN ps.payment_status = 'paid' AND ps.payment_date > ps.due_date 
                    AND (ps.payment_date - ps.due_date) BETWEEN 8 AND 15 
                    THEN ps.schedule_id 
                END) as late_8_15,
                COUNT(DISTINCT CASE 
                    WHEN ps.payment_status = 'paid' AND ps.payment_date > ps.due_date 
                    AND (ps.payment_date - ps.due_date) BETWEEN 16 AND 30 
                    THEN ps.schedule_id 
                END) as late_16_30,
                COUNT(DISTINCT CASE 
                    WHEN ps.payment_status = 'paid' AND ps.payment_date > ps.due_date 
                    AND (ps.payment_date - ps.due_date) > 30 
                    THEN ps.schedule_id 
                END) as late_30_plus,
                COUNT(DISTINCT CASE 
                    WHEN ps.payment_status = 'pending' AND ps.due_date < CURRENT_DATE 
                    THEN ps.schedule_id 
                END) as missed_payments,
                
                -- Balance Metrics
                COALESCE(SUM(l.outstanding_balance), 0) as total_outstanding,
                COALESCE(SUM(l.principal_amount), 0) as total_borrowed,
                
                -- Loan Metrics
                COUNT(DISTINCT l.loan_id) as total_loans,
                COUNT(DISTINCT CASE WHEN l.loan_status = 'completed' THEN l.loan_id END) as completed_loans,
                COUNT(DISTINCT CASE WHEN l.loan_status = 'active' THEN l.loan_id END) as active_loans,
                COUNT(DISTINCT CASE WHEN l.loan_status = 'defaulted' THEN l.loan_id END) as defaulted_loans,
                
                -- Credit Mix
                MAX(CASE WHEN l.payment_frequency = 'daily' THEN 1 ELSE 0 END) as has_daily,
                MAX(CASE WHEN l.payment_frequency = 'monthly' THEN 1 ELSE 0 END) as has_monthly,
                
                -- Client Age (in years)
                EXTRACT(YEAR FROM AGE(CURRENT_DATE, c.created_at)) as years_as_client
                
            FROM clients c
            LEFT JOIN loans l ON c.client_id = l.client_id
            LEFT JOIN payment_schedule ps ON l.loan_id = ps.loan_id
            WHERE c.client_id = ?
            GROUP BY c.client_id, c.created_at
        ");
        
        $stmt->execute([$client_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Calculate Payment History Score (40 points max)
     */
    private function calculatePaymentHistory($factors) {
        if ($factors['total_scheduled_payments'] == 0) {
            return 20; // New client, give moderate score
        }
        
        // Point system
        $points = $factors['on_time_payments'];
        $points -= $factors['late_1_7'] * 0.5;
        $points -= $factors['late_8_15'] * 1;
        $points -= $factors['late_16_30'] * 3;
        $points -= $factors['late_30_plus'] * 5;
        $points -= $factors['missed_payments'] * 10;
        
        $score = ($points / $factors['total_scheduled_payments']) * 40;
        return max(0, min(40, $score));
    }
    
    /**
     * Calculate Balance Ratio Score (25 points max)
     */
    private function calculateBalanceRatio($factors) {
        if ($factors['total_borrowed'] == 0) {
            return 25; // No debt is good
        }
        
        $ratio = $factors['total_outstanding'] / $factors['total_borrowed'];
        
        if ($ratio < 0.30) return 25;
        if ($ratio < 0.50) return 20;
        if ($ratio < 0.75) return 15;
        if ($ratio < 0.90) return 10;
        return 5;
    }
    
    /**
     * Calculate Loan Completion Rate Score (15 points max)
     */
    private function calculateCompletionRate($factors) {
        if ($factors['total_loans'] == 0) {
            return 15; // New client, give benefit of doubt
        }
        
        $rate = $factors['completed_loans'] / $factors['total_loans'];
        
        if ($rate >= 0.90) return 15;
        if ($rate >= 0.75) return 12;
        if ($rate >= 0.60) return 9;
        if ($rate >= 0.40) return 6;
        return 3;
    }
    
    /**
     * Calculate Payment Consistency Score (10 points max)
     */
    private function calculateConsistency($factors) {
        $total_late = $factors['late_1_7'] + $factors['late_8_15'] + 
                      $factors['late_16_30'] + $factors['late_30_plus'];
        
        if ($factors['total_scheduled_payments'] == 0) {
            return 10; // New client
        }
        
        $late_ratio = $total_late / $factors['total_scheduled_payments'];
        
        if ($late_ratio == 0) return 10;        // Perfect
        if ($late_ratio < 0.10) return 8;       // Very good
        if ($late_ratio < 0.25) return 6;       // Good
        if ($late_ratio < 0.50) return 4;       // Fair
        return 2;                                // Poor
    }
    
    /**
     * Calculate Credit Mix Score (5 points max)
     */
    private function calculateCreditMix($factors) {
        if ($factors['has_daily'] && $factors['has_monthly']) return 5;
        if ($factors['has_daily'] || $factors['has_monthly']) return 3;
        if ($factors['total_loans'] > 0) return 2;
        return 0; // No loans yet
    }
    
    /**
     * Calculate Recent Behavior Score (5 points max)
     * Based on last 90 days
     */
    private function calculateRecentBehavior($client_id) {
        $stmt = $this->db->prepare("
            SELECT 
                COUNT(*) as recent_payments,
                SUM(CASE WHEN ps.payment_status = 'paid' AND ps.payment_date > ps.due_date THEN 1 ELSE 0 END) as recent_late,
                SUM(CASE WHEN ps.payment_status = 'pending' AND ps.due_date < CURRENT_DATE THEN 1 ELSE 0 END) as recent_missed
            FROM payment_schedule ps
            JOIN loans l ON ps.loan_id = l.loan_id
            WHERE l.client_id = ?
            AND ps.due_date >= CURRENT_DATE - INTERVAL '90 days'
        ");
        $stmt->execute([$client_id]);
        $recent = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($recent['recent_payments'] == 0) return 5; // No recent activity, neutral
        if ($recent['recent_missed'] > 0) return 0;    // Missed payment in last 90 days
        if ($recent['recent_late'] == 0) return 5;     // Perfect recent record
        if ($recent['recent_late'] <= 2) return 3;     // 1-2 late payments
        return 1;                                       // 3+ late payments
    }
    
    /**
     * Calculate Bonus Points
     */
    private function calculateBonuses($factors) {
        $bonus = 0;
        
        // Long-term client (3+ years)
        if ($factors['years_as_client'] >= 3) {
            $bonus += 20;
        } elseif ($factors['years_as_client'] >= 1) {
            $bonus += 10;
        }
        
        // Perfect payment record (no late payments)
        $total_late = $factors['late_1_7'] + $factors['late_8_15'] + 
                      $factors['late_16_30'] + $factors['late_30_plus'] + 
                      $factors['missed_payments'];
        if ($factors['total_scheduled_payments'] > 0 && $total_late == 0) {
            $bonus += 25;
        }
        
        // Multiple successful loans
        if ($factors['completed_loans'] >= 3) {
            $bonus += 15;
        } elseif ($factors['completed_loans'] >= 1) {
            $bonus += 5;
        }
        
        // No outstanding balance (fully paid)
        if ($factors['total_outstanding'] == 0 && $factors['total_borrowed'] > 0) {
            $bonus += 10;
        }
        
        return $bonus;
    }
    
    /**
     * Calculate Penalty Points
     */
    private function calculatePenalties($factors) {
        $penalty = 0;
        
        // Active defaults
        if ($factors['defaulted_loans'] > 0) {
            $penalty += 100 * $factors['defaulted_loans'];
        }
        
        // Frequent late payments (more than 30% late)
        if ($factors['total_scheduled_payments'] > 0) {
            $late_ratio = ($factors['late_16_30'] + $factors['late_30_plus']) / 
                         $factors['total_scheduled_payments'];
            if ($late_ratio > 0.30) {
                $penalty += 50;
            }
        }
        
        // Multiple missed payments
        if ($factors['missed_payments'] > 5) {
            $penalty += 30;
        }
        
        return $penalty;
    }
    
    /**
     * Update client credit score and log in history
     */
    private function updateClientScore($client_id, $new_score, $components) {
        // Get old score
        $stmt = $this->db->prepare("SELECT credit_score FROM clients WHERE client_id = ?");
        $stmt->execute([$client_id]);
        $result = $stmt->fetch();
        $old_score = $result ? $result['credit_score'] : null;
        
        // Update client table
        $stmt = $this->db->prepare("
            UPDATE clients 
            SET credit_score = ?, 
                last_score_update = CURRENT_TIMESTAMP,
                score_change_last_month = ? - COALESCE(credit_score, 650),
                score_trend = CASE 
                    WHEN ? > COALESCE(credit_score, 650) THEN 'improving'
                    WHEN ? < COALESCE(credit_score, 650) THEN 'declining'
                    ELSE 'stable'
                END
            WHERE client_id = ?
        ");
        $stmt->execute([$new_score, $new_score, $new_score, $new_score, $client_id]);
        
        // Log in history
        $stmt = $this->db->prepare("
            INSERT INTO credit_score_history (
                client_id, old_score, new_score, change_amount, change_reason,
                payment_history_score, balance_ratio_score, completion_rate_score,
                consistency_score, credit_mix_score, recent_behavior_score,
                bonuses, penalties, calculated_by, calculation_method
            ) VALUES (?, ?, ?, ?, 'Automatic calculation', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'auto')
        ");
        
        $stmt->execute([
            $client_id,
            $old_score,
            $new_score,
            $new_score - ($old_score ?? $new_score),
            $components['payment_history'],
            $components['balance_ratio'],
            $components['completion_rate'],
            $components['consistency'],
            $components['credit_mix'],
            $components['recent_behavior'],
            $components['bonuses'],
            $components['penalties'],
            $_SESSION['user_id'] ?? null
        ]);
        
        return true;
    }
}
?>