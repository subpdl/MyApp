<?php

/**
 * Class DateConverter
 * Handles conversions between Bikram Sambat (BS) and Anno Domini (AD) date systems.
 * The logic is based on pre-calculated data for years 2000-2090 BS and 1944-2033 AD.
 */
class DateConverter
{
    // Data for BS to AD conversion (Days in Nepali months from 2000 BS to 2090 BS)
    private $nepdays = [
        30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 29, 31, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31,
        31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31,
        31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31, 30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31,
        31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30, 31, 31, 32, 31, 32, 30, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31, 30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31,
        31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30, 31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31, 30, 32, 31, 32, 31, 31, 29, 30, 30, 29, 29, 31,
        31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30, 31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31, 31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30,
        31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30, 31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31, 31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30,
        31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31, 31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31, 31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 31, 32, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        30, 32, 31, 32, 31, 31, 29, 30, 29, 30, 29, 31, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 29, 31, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31,
        31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30, 31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31,
        31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30, 31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30,
        31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30, 31, 31, 32, 32, 31, 30, 30, 30, 29, 30, 30, 30,
        30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 30, 30, 31, 31, 32, 31, 31, 30, 30, 30, 29, 30, 30, 30,
        31, 31, 32, 31, 31, 30, 30, 30, 29, 30, 30, 30, 31, 32, 31, 32, 30, 31, 30, 30, 29, 30, 30, 30,
        30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 30, 30, 31, 31, 32, 31, 31, 31, 30, 30, 29, 30, 30, 30,
        30, 31, 32, 32, 30, 31, 30, 30, 29, 30, 30, 30, 30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 30, 30,
        30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 30, 30
    ];
    private $monthsofengyear = [0, 31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    private $monthsofengleapyear = [0, 31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    private $nepaliMonths = ["", "वैशाख", "जेठ", "असार", "श्रावण", "भदौ", "असोज", "कार्तिक", "मंसिर", "पुष", "माघ", "फागुन", "चैत्र"];
    private $englishMonths = ["", "January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
    private $nepaliDays = ["", "आइतबार", "सोमबार", "मंगलबार", "बुधबार", "बिहिबार", "शुक्रबार", "शनिबार"];
    private $englishDays = ["", "Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];

    public function bsToAd($nepyear, $nepmonth, $nepday)
    {
        if ($nepyear < 2000 || $nepyear > 2090 || $nepmonth < 1 || $nepmonth > 12 || $nepday < 1 || $nepday > 32) {
            return "Error: Invalid BS date provided. Please check the range (Year: 2000-2090).";
        }

        $sny = 2000; $snm = 1; $snd = 1;
        $sey = 1943; $sem = 4; $sed = 14;
        $dayOfWeekIndex = 4;

        $totaldayscount = 0;
        $nepdiff = $nepyear - $sny;

        if ($nepdiff == 0) {
            for ($k = 0; $k < ($nepmonth - 1); $k++) {
                $totaldayscount += $this->nepdays[$k];
            }
        } else {
            $months = $nepdiff * 12;
            for ($i = 0; $i < $months; $i++) {
                $totaldayscount += $this->nepdays[$i];
            }
            for ($j = $i; $j < ($i + ($nepmonth - 1)); $j++) {
                $totaldayscount += $this->nepdays[$j];
            }
        }
        $totaldayscount += $nepday - $snd;

        $iey = $sey; $iem = $sem; $ied = $sed;
        while ($totaldayscount != 0) {
            $endday = $this->isLeap($iey) ? $this->monthsofengleapyear[$iem] : $this->monthsofengyear[$iem];
            $ied++; $dayOfWeekIndex++;
            if ($ied > $endday) {
                $iem++; $ied = 1;
                if ($iem > 12) {
                    $iey++; $iem = 1;
                }
            }
            if ($dayOfWeekIndex > 7) { $dayOfWeekIndex = 1; }
            $totaldayscount--;
        }
        return "{$this->englishDays[$dayOfWeekIndex]}, {$this->englishMonths[$iem]} {$ied}, {$iey}";
    }

    /**
     * Converts an AD date to a formatted, human-readable BS date string with Nepali numerals.
     * Example: "आइतबार, वैशाख १, २०८१"
     * @param int $engyear
     * @param int $engmonth
     * @param int $engday
     * @return string
     */
    public function getFormattedBsDate(int $engyear, int $engmonth, int $engday): string
    {
        if ($engyear < 1944 || $engyear > 2033) {
            return "N/A";
        }
        try {
            $startDate = new DateTime("1943-04-14");
            $endDate = new DateTime("{$engyear}-{$engmonth}-{$engday}");
            $totaldayscount = $startDate->diff($endDate)->days;
        } catch (Exception $e) {
            return "Invalid Date";
        }

        $iny = 2000; $inm = 1; $ind = 1;
        $dayOfWeekIndex = 4; // Corresponds to Wednesday for the start date
        $nepdaysIndex = 0;

        while ($totaldayscount > 0) {
            $endday = $this->nepdays[$nepdaysIndex];
            $ind++; $dayOfWeekIndex++;
            if ($ind > $endday) {
                $ind = 1; $inm++; $nepdaysIndex++;
                if ($inm > 12) { $inm = 1; $iny++; }
            }
            if ($dayOfWeekIndex > 7) { $dayOfWeekIndex = 1; }
            $totaldayscount--;
        }
        return $this->convertToNepaliNumbers("{$this->nepaliDays[$dayOfWeekIndex]}, {$this->nepaliMonths[$inm]} {$ind}, {$iny}");
    }

    public function adToBs($engyear, $engmonth, $engday)
    {
        if ($engyear < 1944 || $engyear > 2033) {
            return "Error: Invalid AD date provided. Please check the range (Year: 1944-2033).";
        }
        
        try {
            $startDate = new DateTime("1943-04-14");
            $endDate = new DateTime("{$engyear}-{$engmonth}-{$engday}");
            if ($endDate < $startDate) {
                return "Error: Date must be after April 14, 1943.";
            }
            $totaldayscount = $startDate->diff($endDate)->days;
        } catch (Exception $e) {
            return "Error: Invalid AD date format.";
        }
        
        $sny = 2000; $snm = 1; $snd = 1;
        $dayOfWeekIndex = 4;

        $iny = $sny; $inm = $snm; $ind = $snd;
        $nepdaysIndex = 0;

        while ($totaldayscount != 0) {
            $endday = $this->nepdays[$nepdaysIndex];
            $ind++; $dayOfWeekIndex++;
            if ($ind > $endday) {
                $nepdaysIndex++; $inm++; $ind = 1;
                if ($inm > 12) {
                    $iny++; $inm = 1;
                }
            }
            if ($dayOfWeekIndex > 7) { $dayOfWeekIndex = 1; }
            $totaldayscount--;
        }

        // Format to YYYY-MM-DD to be compatible with Flatpickr and other inputs
        $bsMonth = str_pad($inm, 2, '0', STR_PAD_LEFT);
        $bsDay = str_pad($ind, 2, '0', STR_PAD_LEFT);
        $nepaliDateString = "{$iny}-{$bsMonth}-{$bsDay}";
        return $nepaliDateString;
    }

    private function isLeap(int $year): bool
    {
        return (($year % 4 == 0) && ($year % 100 != 0)) || ($year % 400 == 0);
    }

    /**
     * Converts English numerals in a string to Nepali numerals.
     * @param string $input The string containing English numbers.
     * @return string The string with Nepali numbers.
     */
    private function convertToNepaliNumbers(string $input): string
    {
        $englishNumbers = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $nepaliNumbers = ['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'];
        return str_replace($englishNumbers, $nepaliNumbers, $input);
    }
}