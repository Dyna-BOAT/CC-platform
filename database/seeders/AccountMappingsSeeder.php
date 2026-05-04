<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccountMappingsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = [
            // Bilans uspeha
            ['account_group' => '60', 'aop_code' => '1002', 'description' => 'Приходи од продаје робе'],
            ['account_group' => '61', 'aop_code' => '1005', 'description' => 'Приходи од продаје производа и услуга'],
            ['account_group' => '64,65', 'aop_code' => '1011', 'description' => 'Остали пословни приходи'],
            ['account_group' => '50', 'aop_code' => '1014', 'description' => 'Набавна вредност продате робе'],
            ['account_group' => '51', 'aop_code' => '1015', 'description' => 'Трошкови материјала, горива и енергије'],
            ['account_group' => '52', 'aop_code' => '1016', 'description' => 'Трошкови зарада и лични расходи'],
            ['account_group' => '53', 'aop_code' => '1022', 'description' => 'Трошкови производних услуга'],
            ['account_group' => '55', 'aop_code' => '1024', 'description' => 'Нематеријални трошкови'],
            ['account_group' => '660,661', 'aop_code' => '1028', 'description' => 'Финансијски приходи од повезаних лица'],
            ['account_group' => '663,664', 'aop_code' => '1030', 'description' => 'Позитивне курсне разлике'],
            ['account_group' => '562', 'aop_code' => '1034', 'description' => 'Расходи камата'],
            ['account_group' => '563,564', 'aop_code' => '1035', 'description' => 'Негативне курсне разлике'],
            ['account_group' => '67', 'aop_code' => '1041', 'description' => 'Остали приходи'],
            ['account_group' => '57', 'aop_code' => '1042', 'description' => 'Остали расходи'],

            // Bilans stanja
            ['account_group' => '01', 'aop_code' => '0003', 'description' => 'Нематеријална имовина'],
            ['account_group' => '02', 'aop_code' => '0009', 'description' => 'Некретнине, постројења и опрема'],
            ['account_group' => '04,05', 'aop_code' => '0018', 'description' => 'Дугорочни финансијски пласмани и потраживања'],
            ['account_group' => '28 (део)', 'aop_code' => '0028', 'description' => 'Дугорочна активна временска разграничења'],
            ['account_group' => '288', 'aop_code' => '0029', 'description' => 'Одложена пореска средства'],
            ['account_group' => 'Класа 1', 'aop_code' => '0031', 'description' => 'Залихе'],
            ['account_group' => '20', 'aop_code' => '0038', 'description' => 'Потраживања по основу продаје'],
            ['account_group' => '21,22,27', 'aop_code' => '0044', 'description' => 'Остала краткорочна потраживања'],
            ['account_group' => '23', 'aop_code' => '0048', 'description' => 'Краткорочни финансијски пласмани'],
            ['account_group' => '24', 'aop_code' => '0057', 'description' => 'Готовина и еквиваленти'],
            ['account_group' => '28 (део)', 'aop_code' => '0058', 'description' => 'Краткорочна активна временска разграничења'],
            ['account_group' => '30', 'aop_code' => '0402', 'description' => 'Основни капитал'],
            ['account_group' => '331–337', 'aop_code' => '0407', 'description' => 'Нереализовани губици'],
            ['account_group' => '34', 'aop_code' => '0408', 'description' => 'Нераспоређени добитак'],
            ['account_group' => '40', 'aop_code' => '0416', 'description' => 'Дугорочна резервисања'],
            ['account_group' => '41', 'aop_code' => '0420', 'description' => 'Дугорочне обавезе'],
            ['account_group' => '49 (део)', 'aop_code' => '0428', 'description' => 'Дугорочна пасивна временска разграничења'],
            ['account_group' => '42', 'aop_code' => '0433', 'description' => 'Краткорочне финансијске обавезе'],
            ['account_group' => '430', 'aop_code' => '0441', 'description' => 'Примљени аванси, депозити и кауције'],
            ['account_group' => '43', 'aop_code' => '0442', 'description' => 'Обавезе из пословања'],
            ['account_group' => '44–48', 'aop_code' => '0449', 'description' => 'Остале краткорочне обавезе'],
            ['account_group' => '49', 'aop_code' => '0454', 'description' => 'Краткорочна пасивна временска разграничења'],
        ];

        foreach ($rows as &$row) {
            $row['created_at'] = $now;
            $row['updated_at'] = $now;
        }
        unset($row);

        DB::table('account_mappings')->insert($rows);
    }
}
