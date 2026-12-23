<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * Thay RefreshDatabase cho test xoá, tạo lại bảng (khôi phục, nâng cấp): lệnh đó không nằm trong giao dịch được, nên mỗi test
 * dựng database từ đầu và để test kế tiếp cũng dựng lại.
 */
trait RebuildsDatabase
{
    use RefreshDatabase;

    /** @return list<string> */
    protected function connectionsToTransact(): array
    {
        return [];
    }

    protected function beforeRefreshingDatabase(): void
    {
        RefreshDatabaseState::$migrated = false;
        $this->beforeApplicationDestroyed(function (): void {
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }
}
