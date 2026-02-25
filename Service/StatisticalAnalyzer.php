<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

/**
 * Statistical analysis service for A/B testing.
 * Provides chi-square test for determining statistical significance of variant performance.
 */
class StatisticalAnalyzer
{
    /**
     * Calculate p-value using chi-square test for two proportions.
     *
     * This test determines if the difference in conversion rates between two variants
     * is statistically significant or likely due to random chance.
     *
     * @param int   $conversionsA Conversions for variant A
     * @param int   $sendsA       Total sends for variant A
     * @param int   $conversionsB Conversions for variant B
     * @param int   $sendsB       Total sends for variant B
     *
     * @return float p-value (0-1), where p < 0.05 indicates 95% confidence
     */
    public function calculatePValue(int $conversionsA, int $sendsA, int $conversionsB, int $sendsB): float
    {
        // Avoid division by zero
        if ($sendsA === 0 || $sendsB === 0) {
            return 1.0; // No significance if no data
        }

        // Total conversions and sends across both variants
        $totalConversions = $conversionsA + $conversionsB;
        $totalSends       = $sendsA + $sendsB;

        // Expected conversion rate under null hypothesis (equal conversion rates)
        $expectedRate = $totalSends > 0 ? $totalConversions / $totalSends : 0;

        // Expected conversions for each variant under null hypothesis
        $expectedA = $sendsA * $expectedRate;
        $expectedB = $sendsB * $expectedRate;

        // Expected non-conversions
        $expectedNonConvA = $sendsA - $expectedA;
        $expectedNonConvB = $sendsB - $expectedB;

        // Avoid division by zero in chi-square calculation
        if ($expectedA <= 0 || $expectedB <= 0 || $expectedNonConvA <= 0 || $expectedNonConvB <= 0) {
            return 1.0; // No significance if expected values are zero
        }

        // Calculate chi-square statistic
        $chiSquare = 0.0;
        $chiSquare += pow($conversionsA - $expectedA, 2) / $expectedA;
        $chiSquare += pow($conversionsB - $expectedB, 2) / $expectedB;
        $chiSquare += pow(($sendsA - $conversionsA) - $expectedNonConvA, 2) / $expectedNonConvA;
        $chiSquare += pow(($sendsB - $conversionsB) - $expectedNonConvB, 2) / $expectedNonConvB;

        // Convert chi-square to p-value (degrees of freedom = 1 for 2x2 contingency table)
        $pValue = 1.0 - $this->chiSquareCDF($chiSquare, 1);

        return max(0.0, min(1.0, $pValue)); // Clamp to [0, 1]
    }

    /**
     * Determine if the difference is statistically significant.
     *
     * @param float $pValue    Calculated p-value
     * @param float $threshold Significance threshold (default: 0.05 for 95% confidence)
     *
     * @return bool True if statistically significant
     */
    public function isStatisticallySignificant(float $pValue, float $threshold = 0.05): bool
    {
        return $pValue < $threshold;
    }

    /**
     * Calculate confidence level from p-value.
     *
     * @param float $pValue Calculated p-value
     *
     * @return float Confidence level (0-100), e.g., 95.0 for p=0.05
     */
    public function calculateConfidenceLevel(float $pValue): float
    {
        return (1.0 - $pValue) * 100.0;
    }

    /**
     * Check if minimum sample size requirement is met.
     *
     * @param int $sendsA       Sends for variant A
     * @param int $sendsB       Sends for variant B
     * @param int $minSampleSize Minimum required sends per variant (default: 100)
     *
     * @return bool True if both variants meet minimum sample size
     */
    public function meetsMinimumSampleSize(int $sendsA, int $sendsB, int $minSampleSize = 100): bool
    {
        return $sendsA >= $minSampleSize && $sendsB >= $minSampleSize;
    }

    /**
     * Calculate chi-square cumulative distribution function (CDF).
     *
     * Approximation using gamma function for degrees of freedom = 1.
     *
     * @param float $x  Chi-square statistic
     * @param int   $df Degrees of freedom
     *
     * @return float CDF value (0-1)
     */
    private function chiSquareCDF(float $x, int $df): float
    {
        if ($x <= 0) {
            return 0.0;
        }

        // For df = 1, chi-square distribution is related to standard normal
        // P(X^2 <= x) = 2 * P(Z <= sqrt(x)) - 1, where Z ~ N(0,1)
        if (1 === $df) {
            return 2.0 * $this->normalCDF(sqrt($x)) - 1.0;
        }

        // For other df, use incomplete gamma function approximation
        // P(X^2 <= x) = P(k, x/2) / Gamma(k), where k = df/2
        $k = $df / 2.0;

        return $this->incompleteGamma($k, $x / 2.0) / $this->gamma($k);
    }

    /**
     * Standard normal cumulative distribution function.
     *
     * @param float $x Value
     *
     * @return float CDF value (0-1)
     */
    private function normalCDF(float $x): float
    {
        // Using error function approximation
        return 0.5 * (1.0 + $this->erf($x / sqrt(2.0)));
    }

    /**
     * Error function approximation.
     *
     * @param float $x Value
     *
     * @return float erf(x)
     */
    private function erf(float $x): float
    {
        // Abramowitz and Stegun approximation
        $sign = $x < 0 ? -1 : 1;
        $x    = abs($x);

        $a1 = 0.254829592;
        $a2 = -0.284496736;
        $a3 = 1.421413741;
        $a4 = -1.453152027;
        $a5 = 1.061405429;
        $p  = 0.3275911;

        $t   = 1.0 / (1.0 + $p * $x);
        $erf = 1.0 - ((((($a5 * $t + $a4) * $t) + $a3) * $t + $a2) * $t + $a1) * $t * exp(-$x * $x);

        return $sign * $erf;
    }

    /**
     * Gamma function approximation.
     *
     * @param float $z Value
     *
     * @return float Gamma(z)
     */
    private function gamma(float $z): float
    {
        // Stirling's approximation for z > 0.5
        if ($z > 0.5) {
            return sqrt(2.0 * M_PI / $z) * pow($z / M_E, $z);
        }

        // For z = 0.5, Gamma(0.5) = sqrt(pi)
        if (abs($z - 0.5) < 0.01) {
            return sqrt(M_PI);
        }

        // Use reflection formula for z < 0.5
        return M_PI / (sin(M_PI * $z) * $this->gamma(1.0 - $z));
    }

    /**
     * Incomplete gamma function approximation.
     *
     * @param float $a Parameter
     * @param float $x Value
     *
     * @return float P(a, x)
     */
    private function incompleteGamma(float $a, float $x): float
    {
        if ($x <= 0) {
            return 0.0;
        }

        // Series expansion for small x
        if ($x < $a + 1.0) {
            $sum  = 1.0 / $a;
            $term = 1.0 / $a;

            for ($n = 1; $n <= 100; ++$n) {
                $term *= $x / ($a + $n);
                $sum  += $term;

                if (abs($term) < 1e-10) {
                    break;
                }
            }

            return pow($x, $a) * exp(-$x) * $sum;
        }

        // Continued fraction for large x
        $b   = $x + 1.0 - $a;
        $c   = 1.0 / 1e-30;
        $d   = 1.0 / $b;
        $h   = $d;

        for ($i = 1; $i <= 100; ++$i) {
            $an = -$i * ($i - $a);
            $b += 2.0;
            $d  = $an * $d + $b;

            if (abs($d) < 1e-30) {
                $d = 1e-30;
            }

            $c = $b + $an / $c;

            if (abs($c) < 1e-30) {
                $c = 1e-30;
            }

            $d   = 1.0 / $d;
            $del = $d * $c;
            $h  *= $del;

            if (abs($del - 1.0) < 1e-10) {
                break;
            }
        }

        return $this->gamma($a) - pow($x, $a) * exp(-$x) * $h;
    }
}
