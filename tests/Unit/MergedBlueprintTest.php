<?php

namespace Tests\Unit;

use App\Support\Database\MergedBlueprint;
use PHPUnit\Framework\TestCase;

/** Cài mới trên MySQL: ít lệnh hơn, bảng như nhau. Cấu trúc thật được CI dựng trên MySQL 8.4 (job mysql) */
class MergedBlueprintTest extends TestCase
{
    public function test_keys_go_into_the_create_statement()
    {
        $this->assertSame([
            "create table `a` (`id` bigint, `b_id` bigint, constraint `a_b_foreign` foreign key (`b_id`) references `b` (`id`), index `a_i`(`b_id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci' engine = InnoDB",
        ], MergedBlueprint::merge([
            "create table `a` (`id` bigint, `b_id` bigint) default character set utf8mb4 collate 'utf8mb4_unicode_ci' engine = InnoDB",
            'alter table `a` add constraint `a_b_foreign` foreign key (`b_id`) references `b` (`id`)',
            'alter table `a` add index `a_i`(`b_id`)',
        ]));
    }

    public function test_only_neighbouring_adds_on_one_table_are_joined()
    {
        $this->assertSame([
            'alter table `a` add `x` int null after `id`, add unique `a_x`(`x`)',
            'alter table `a` drop column `y`',
            'alter table `a` add `z` int',
            'alter table `b` add `z` int',
            'update `b` set `z` = 1',
            'alter table `b` add index `b_z`(`z`)',
        ], MergedBlueprint::merge([
            'alter table `a` add `x` int null after `id`',
            'alter table `a` add unique `a_x`(`x`)',
            'alter table `a` drop column `y`',
            'alter table `a` add `z` int',
            'alter table `b` add `z` int',
            'update `b` set `z` = 1',
            'alter table `b` add index `b_z`(`z`)',
        ]));
    }
}
