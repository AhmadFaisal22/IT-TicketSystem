<?php

namespace App\Exports;

use App\Models\SecurityLog;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class SecurityLogsExport extends StringValueBinder implements FromCollection, WithCustomValueBinder, WithHeadings, WithMapping
{
    public function __construct(private Collection $events, private string $locale) {}

    public function collection(): Collection
    {
        return $this->events;
    }

    public function headings(): array
    {
        return $this->locale === 'zh'
            ? ['时间 (UTC)', '操作人 ID', '操作人', '操作', '涉及账号 ID', '涉及账号', '原角色', '新角色', 'IP 地址', '结果']
            : ['Time (UTC)', 'Actor ID', 'Actor', 'Action', 'Account ID', 'Account', 'Previous role', 'New role', 'IP address', 'Result'];
    }

    public function map($event): array
    {
        return [
            $event->created_at->utc()->toDateTimeString(), $event->actor_id, $event->actor_name,
            SecurityLog::ACTIONS[$event->action][$this->locale] ?? $event->action,
            $event->target_id, $event->target_name, $event->previous_role, $event->new_role, $event->ip_address,
            SecurityLog::RESULTS[$event->result][$this->locale] ?? $event->result,
        ];
    }
}
