<?php

namespace Database\Seeders\Demo;

/**
 * Who is on the demo platform (PB-46, rewritten for account types in PB-70): invented Maldivian
 * people and businesses. Every name, date of birth, ID number, salary and business is made up;
 * no real person or business is used. The UAT testers are in Testers; Cast brings both to life.
 *
 * - INVESTORS: Individuals who only invest.
 * - INDIVIDUALS: Individuals who borrow, some of whom also invest ('invests').
 * - SMES: businesses, which only borrow.
 *
 * 'joined' is how many days ago they registered; 'reviewed' how many days ago their last periodic
 * KYC review was (null: not yet due one). Borrowers are reviewed every 90 days, investors yearly.
 *
 * The financial answers are chosen for the grades the real models give (PB-70: a bell shape, about
 * 10/20/35/25/10 from A to E for each model). Nothing here writes a grade: the requests are scored
 * as they are submitted. risk-service/tests/test_demo_grades.py fails if a grade changes.
 */
final class People
{
    /** Individuals who only invest. */
    public const INVESTORS = [
        // The presenter's investors (logins in DatabaseSeeder).
        'ibrahim' => ['name' => 'Ibrahim Rasheed', 'email' => 'investor@example.com', 'born' => '1988-10-19', 'address' => 'hulhumale', 'joined' => 455, 'reviewed' => 200],
        'zeena' => ['name' => 'Zeena Ahmed', 'email' => 'shariah-investor@example.com', 'born' => '1991-01-03', 'address' => 'male_maafannu', 'joined' => 440, 'reviewed' => 290, 'shariah' => true],
        // The crowd. Lamya's review is due soon and Imran's overdue.
        'imran' => ['name' => 'Imran Mohamed', 'born' => '1973-01-03', 'address' => 'fuvahmulah', 'joined' => 470, 'reviewed' => 372],
        'lamya' => ['name' => 'Lamya Waheed', 'born' => '1993-07-01', 'address' => 'hulhumale', 'joined' => 460, 'reviewed' => 355],
        'naail' => ['name' => 'Naail Hameed', 'born' => '1978-04-10', 'address' => 'male', 'joined' => 465, 'reviewed' => 120],
        'shirufa' => ['name' => 'Shirufa Ali', 'born' => '1983-11-17', 'address' => 'addu', 'joined' => 464, 'reviewed' => 150],
        'raufa' => ['name' => 'Raufa Saeed', 'born' => '1980-01-19', 'address' => 'villimale', 'joined' => 458, 'reviewed' => 90],
        'hassan' => ['name' => 'Hassan Rasheed', 'born' => '1983-09-10', 'address' => 'kulhudhuffushi', 'joined' => 456, 'reviewed' => 60],
        'azim' => ['name' => 'Azim Latheef', 'born' => '1985-06-03', 'address' => 'thinadhoo', 'joined' => 452, 'reviewed' => 100],
        'sana' => ['name' => 'Sana Mohamed', 'born' => '1995-09-16', 'address' => 'eydhafushi', 'joined' => 450, 'reviewed' => 45],
        'khadheeja' => ['name' => 'Khadheeja Nazima', 'born' => '1976-05-28', 'address' => 'naifaru', 'joined' => 448, 'reviewed' => 70],
        'vishan' => ['name' => 'Ibrahim Vishan', 'born' => '1990-12-09', 'address' => 'maafushi', 'joined' => 446, 'reviewed' => 130],
    ];

    /**
     * Individuals who borrow. 'finances': monthly income, monthly repayments elsewhere, years
     * employed, housing, open facilities, late payments in two years. 'report' is a problem in
     * their latest credit report, for a request whose automatic checks need manual review; each
     * fails exactly one check. Overdue has to be someone who declares repayments: the variant
     * would add an undeclared facility to anyone else's report, failing a second check.
     */
    public const INDIVIDUALS = [
        // Invest and borrow. Ahmed Shiyam is the presenter's borrower: KYC review overdue.
        'shiyam' => ['name' => 'Ahmed Shiyam', 'email' => 'borrower@example.com', 'born' => '1991-02-17', 'address' => 'male', 'joined' => 300, 'reviewed' => 97,
            'finances' => [28_500, 3_200, 6, 'rent', 2, 1], 'invests' => 280, 'report' => 'overdue'],
        'saaid' => ['name' => 'Mohamed Saaid', 'born' => '1986-04-22', 'address' => 'villimale', 'joined' => 440, 'reviewed' => 45,
            'finances' => [42_000, 1_200, 10, 'own_with_home_loan', 4, 0], 'invests' => 250],
        'nadha' => ['name' => 'Aishath Nadha', 'born' => '1985-08-08', 'address' => 'hulhumale', 'joined' => 90, 'reviewed' => 20,
            'finances' => [34_000, 2_200, 8, 'own_with_home_loan', 3, 0], 'invests' => 60],
        'imad' => ['name' => 'Ibrahim Imad', 'born' => '1984-03-04', 'address' => 'male_maafannu', 'joined' => 80, 'reviewed' => null,
            'finances' => [38_000, 2_500, 9, 'own_with_home_loan', 4, 0], 'invests' => 50],

        // Borrow only. Yoosuf Rameez is the one with an overdue payment.
        'rameez' => ['name' => 'Yoosuf Rameez', 'born' => '1981-02-14', 'address' => 'maafushi', 'joined' => 170, 'reviewed' => 25,
            'finances' => [24_000, 2_000, 5, 'own', 2, 0]],
        'abdulla' => ['name' => 'Abdulla Rasheed', 'born' => '1979-08-17', 'address' => 'eydhafushi', 'joined' => 385, 'reviewed' => 50,
            'finances' => [16_000, 2_500, 10, 'family_home', 2, 0]],
        'shaufa' => ['name' => 'Mariyam Shaufa', 'born' => '1994-02-06', 'address' => 'kulhudhuffushi', 'joined' => 90, 'reviewed' => 20,
            'finances' => [16_500, 1_200, 3, 'family_home', 1, 0]],
        'zaha' => ['name' => 'Fathimath Zaha', 'born' => '1987-10-04', 'address' => 'naifaru', 'joined' => 45, 'reviewed' => 10,
            'finances' => [45_000, 1_500, 10, 'own_with_home_loan', 4, 0], 'report' => 'name-mismatch'],
        'riza' => ['name' => 'Ahmed Riza', 'born' => '1990-05-08', 'address' => 'addu', 'joined' => 40, 'reviewed' => null,
            'finances' => [25_000, 4_500, 4, 'rent', 3, 0]],
        'shakir' => ['name' => 'Hussain Shakir', 'born' => '1989-06-12', 'address' => 'kulhudhuffushi', 'joined' => 35, 'reviewed' => null,
            'finances' => [26_000, 2_000, 7, 'own', 3, 0]],
        'waheeda' => ['name' => 'Mariyam Waheeda', 'born' => '1992-03-30', 'address' => 'thinadhoo', 'joined' => 150, 'reviewed' => 40,
            'finances' => [19_000, 2_400, 4, 'rent', 2, 0]],
        'nafha' => ['name' => 'Aminath Nafha', 'born' => '1990-09-21', 'address' => 'hulhumale', 'joined' => 30, 'reviewed' => null,
            'finances' => [30_000, 2_000, 6, 'own_with_home_loan', 3, 0]],
        'adam' => ['name' => 'Adam Shareef', 'born' => '1993-01-25', 'address' => 'fuvahmulah', 'joined' => 28, 'reviewed' => null,
            'finances' => [21_000, 1_800, 5, 'own', 2, 0]],
        'looza' => ['name' => 'Fathimath Looza', 'born' => '1988-07-07', 'address' => 'male', 'joined' => 50, 'reviewed' => null,
            'finances' => [28_000, 2_600, 7, 'own', 3, 0]],
        'hamdhan' => ['name' => 'Ahmed Hamdhan', 'born' => '2000-11-02', 'address' => 'villimale', 'joined' => 25, 'reviewed' => null,
            'finances' => [17_000, 3_000, 2, 'rent', 2, 0]],
    ];

    /**
     * Businesses. 'owner': the owner's monthly repayments, housing, open facilities and late
     * payments (what the credit report is checked against). 'business': name, registration number,
     * sector, years trading, monthly profit, revenue this year, revenue last year, monthly
     * commitments, employees, part of a franchise. Monthly revenue is a twelfth of this year's.
     */
    public const SMES = [
        // The presenter's SMEs. Reef Breeze's KYC review is due soon.
        'zoona' => ['name' => 'Mariyam Zoona', 'email' => 'sme@example.com', 'born' => '1979-01-02', 'address' => 'fuvahmulah', 'joined' => 300, 'reviewed' => 80,
            'owner' => [8_000, 'own_with_home_loan', 3, 0], 'business' => ['Reef Breeze Guest House', 'SP-0217/2019', 'tourism', 7, 38_000, 1_200_000, 1_260_000, 4_500, 5, false]],
        'cellar' => ['name' => 'Ali Rasheed', 'email' => 'prohibited-sector-borrower@example.com', 'born' => '1976-04-20', 'address' => 'male', 'joined' => 210, 'reviewed' => 40,
            'owner' => [6_000, 'own', 3, 0], 'business' => ['Resort Cellar Supplies', 'SP-0388/2020', 'alcohol_tobacco', 6, 26_000, 980_000, 940_000, 4_000, 5, false]],
        // The Mudarabah with business reports, one of them waiting for review.
        'grill' => ['name' => 'Ali Nizar', 'born' => '1983-12-06', 'address' => 'male', 'joined' => 200, 'reviewed' => 35,
            'owner' => [5_000, 'own', 4, 0], 'business' => ['Artificial Beach Grill', 'SP-0517/2022', 'food_and_beverage', 4, 32_000, 1_150_000, 1_000_000, 3_000, 5, false]],

        'shareef' => ['name' => 'Ali Shareef', 'born' => '1979-07-04', 'address' => 'kulhudhuffushi', 'joined' => 330, 'reviewed' => 20,
            'owner' => [3_000, 'own', 2, 0], 'business' => ['Atoll Mart', 'SP-0275/2016', 'retail', 10, 31_000, 1_440_000, 1_400_000, 1_500, 3, false]],
        'raniya' => ['name' => 'Aminath Raniya', 'born' => '1988-04-16', 'address' => 'thinadhoo', 'joined' => 300, 'reviewed' => 25,
            'owner' => [2_500, 'own_with_home_loan', 3, 0], 'business' => ['Thinadhoo Family Pharmacy', 'SP-0333/2018', 'health', 8, 27_000, 960_000, 880_000, 0, 4, false]],
        'naseer' => ['name' => 'Ismail Naseer', 'born' => '1975-04-13', 'address' => 'fonadhoo', 'joined' => 310, 'reviewed' => 50,
            'owner' => [7_000, 'own', 3, 0], 'business' => ['Fonadhoo Builders', 'SP-0093/2020', 'construction', 6, 52_000, 1_900_000, 1_700_000, 5_500, 3, false]],
        'hawwa' => ['name' => 'Hawwa Nashida', 'born' => '1982-05-09', 'address' => 'maafushi', 'joined' => 150, 'reviewed' => 40,
            'owner' => [4_000, 'own_with_home_loan', 3, 0], 'business' => ['Reef Dive Supplies', 'SP-0634/2020', 'tourism', 6, 29_000, 870_000, 830_000, 7_000, 2, false]],
        'shifa' => ['name' => 'Shifa Abdulla', 'born' => '1987-12-03', 'address' => 'eydhafushi', 'joined' => 70, 'reviewed' => null,
            'owner' => [4_000, 'rent', 2, 0], 'business' => ['Handhuvaree Mini Mart', 'SP-0488/2023', 'retail', 3, 18_000, 780_000, 690_000, 2_500, 2, false]],
        'faisal' => ['name' => 'Ahmed Faisal', 'born' => '1985-08-19', 'address' => 'naifaru', 'joined' => 75, 'reviewed' => null,
            'owner' => [3_000, 'family_home', 1, 0], 'business' => ['Green Atoll Farms', 'SP-1004/2023', 'agriculture', 3, 14_000, 420_000, 330_000, 2_500, 2, false]],
        'leena' => ['name' => 'Aminath Leena', 'born' => '1990-07-19', 'address' => 'villimale', 'joined' => 60, 'reviewed' => null,
            'owner' => [2_000, 'own_with_home_loan', 3, 0], 'business' => ['Bright Minds Tutoring', 'SP-0822/2021', 'education', 5, 14_000, 450_000, 410_000, 1_000, 2, false]],
        'zahir' => ['name' => 'Hussain Zahir', 'born' => '1977-07-15', 'address' => 'thinadhoo', 'joined' => 140, 'reviewed' => 20,
            'owner' => [9_000, 'own', 4, 0], 'business' => ['Thinadhoo Marine Works', 'SP-0051/2011', 'manufacturing', 15, 45_000, 2_100_000, 2_350_000, 18_000, 5, false]],
        'rishfa' => ['name' => 'Fathimath Rishfa', 'born' => '1981-02-12', 'address' => 'addu', 'joined' => 130, 'reviewed' => 30,
            'owner' => [6_000, 'own_with_home_loan', 3, 0], 'business' => ['Care Plus Clinic', 'SP-0390/2016', 'health', 10, 40_000, 1_300_000, 1_220_000, 6_000, 12, false]],
        'arif' => ['name' => 'Mohamed Arif', 'born' => '1993-08-13', 'address' => 'kaashidhoo', 'joined' => 120, 'reviewed' => 55,
            'owner' => [3_000, 'family_home', 2, 0], 'business' => ['Kaashidhoo Coconut Co.', 'SP-0911/2023', 'manufacturing', 3, 9_000, 310_000, 300_000, 3_000, 2, false]],
        'inaan' => ['name' => 'Moosa Inaan', 'born' => '1989-01-11', 'address' => 'villimale', 'joined' => 80, 'reviewed' => null,
            'owner' => [4_000, 'rent', 2, 0], 'business' => ['Island Events and Sound', 'SP-0950/2022', 'other_services', 4, 16_000, 610_000, 590_000, 2_000, 5, false]],
        'nuha' => ['name' => 'Aishath Nuha', 'born' => '1992-01-05', 'address' => 'hulhumale', 'joined' => 40, 'reviewed' => null,
            'owner' => [4_000, 'own', 3, 0], 'business' => ['Atoll Roast Coffee', 'SP-0142/2024', 'food_and_beverage', 2, 21_000, 900_000, 640_000, 4_000, 4, true]],
        // The weak one (2 of 6 health checks): profit that can't cover the payment, heavy
        // commitments, falling revenue and a seasonal sector.
        'shazna' => ['name' => 'Hawwa Shazna', 'born' => '1995-10-21', 'address' => 'fuvahmulah', 'joined' => 95, 'reviewed' => 14,
            'owner' => [7_500, 'family_home', 3, 0], 'business' => ['Fuvahmulah Fresh Produce', 'SP-1120/2024', 'agriculture', 2, 6_500, 260_000, 310_000, 5_000, 2, false], 'report' => 'undeclared-debt'],
    ];
}
