<?php

namespace SignageFlow\Hrms\Support;

class IndianStates
{
    public const LIST = [
        ['gst_code' => '01', 'alpha_code' => 'JK', 'name' => 'Jammu & Kashmir'],
        ['gst_code' => '02', 'alpha_code' => 'HP', 'name' => 'Himachal Pradesh'],
        ['gst_code' => '03', 'alpha_code' => 'PB', 'name' => 'Punjab'],
        ['gst_code' => '04', 'alpha_code' => 'CH', 'name' => 'Chandigarh'],
        ['gst_code' => '05', 'alpha_code' => 'UK', 'name' => 'Uttarakhand'],
        ['gst_code' => '06', 'alpha_code' => 'HR', 'name' => 'Haryana'],
        ['gst_code' => '07', 'alpha_code' => 'DL', 'name' => 'Delhi'],
        ['gst_code' => '08', 'alpha_code' => 'RJ', 'name' => 'Rajasthan'],
        ['gst_code' => '09', 'alpha_code' => 'UP', 'name' => 'Uttar Pradesh'],
        ['gst_code' => '10', 'alpha_code' => 'BR', 'name' => 'Bihar'],
        ['gst_code' => '11', 'alpha_code' => 'SK', 'name' => 'Sikkim'],
        ['gst_code' => '12', 'alpha_code' => 'AR', 'name' => 'Arunachal Pradesh'],
        ['gst_code' => '13', 'alpha_code' => 'NL', 'name' => 'Nagaland'],
        ['gst_code' => '14', 'alpha_code' => 'MN', 'name' => 'Manipur'],
        ['gst_code' => '15', 'alpha_code' => 'MZ', 'name' => 'Mizoram'],
        ['gst_code' => '16', 'alpha_code' => 'TR', 'name' => 'Tripura'],
        ['gst_code' => '17', 'alpha_code' => 'ML', 'name' => 'Meghalaya'],
        ['gst_code' => '18', 'alpha_code' => 'AS', 'name' => 'Assam'],
        ['gst_code' => '19', 'alpha_code' => 'WB', 'name' => 'West Bengal'],
        ['gst_code' => '20', 'alpha_code' => 'JH', 'name' => 'Jharkhand'],
        ['gst_code' => '21', 'alpha_code' => 'OR', 'name' => 'Odisha'],
        ['gst_code' => '22', 'alpha_code' => 'CG', 'name' => 'Chhattisgarh'],
        ['gst_code' => '23', 'alpha_code' => 'MP', 'name' => 'Madhya Pradesh'],
        ['gst_code' => '24', 'alpha_code' => 'GJ', 'name' => 'Gujarat'],
        ['gst_code' => '26', 'alpha_code' => 'DN', 'name' => 'Dadra & Nagar Haveli and Daman & Diu'],
        ['gst_code' => '27', 'alpha_code' => 'MH', 'name' => 'Maharashtra'],
        ['gst_code' => '29', 'alpha_code' => 'KA', 'name' => 'Karnataka'],
        ['gst_code' => '30', 'alpha_code' => 'GA', 'name' => 'Goa'],
        ['gst_code' => '31', 'alpha_code' => 'LD', 'name' => 'Lakshadweep'],
        ['gst_code' => '32', 'alpha_code' => 'KL', 'name' => 'Kerala'],
        ['gst_code' => '33', 'alpha_code' => 'TN', 'name' => 'Tamil Nadu'],
        ['gst_code' => '34', 'alpha_code' => 'PY', 'name' => 'Puducherry'],
        ['gst_code' => '35', 'alpha_code' => 'AN', 'name' => 'Andaman & Nicobar Islands'],
        ['gst_code' => '36', 'alpha_code' => 'TS', 'name' => 'Telangana'],
        ['gst_code' => '37', 'alpha_code' => 'AP', 'name' => 'Andhra Pradesh'],
        ['gst_code' => '38', 'alpha_code' => 'LA', 'name' => 'Ladakh'],
    ];

    public static function options(): array
    {
        return array_map(fn (array $row) => [
            'id' => $row['gst_code'],
            'alpha_code' => $row['alpha_code'],
            'name' => $row['name'],
            'label' => "{$row['name']} ({$row['gst_code']})",
        ], self::LIST);
    }

    public static function findByGstCode(?string $gstCode): ?array
    {
        if (! $gstCode) {
            return null;
        }
        $normalized = str_pad(trim($gstCode), 2, '0', STR_PAD_LEFT);
        foreach (self::LIST as $row) {
            if ($row['gst_code'] === $normalized) {
                return $row;
            }
        }

        return null;
    }

    public static function gstCodeToPtCode(?string $gstCode): ?string
    {
        return self::findByGstCode($gstCode)['alpha_code'] ?? null;
    }

    public static function gstCodes(): array
    {
        return array_column(self::LIST, 'gst_code');
    }
}
