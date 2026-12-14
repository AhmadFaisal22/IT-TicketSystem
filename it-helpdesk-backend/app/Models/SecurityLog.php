<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SecurityLog extends Model
{
    public $timestamps = false;

    protected $casts = ['created_at' => 'datetime'];

    public const ACTIONS = [
        'login' => ['en' => 'Password sign-in', 'zh' => '密码登录'],
        'microsoft_login' => ['en' => 'Microsoft sign-in', 'zh' => '微软登录'],
        'logout' => ['en' => 'Sign-out', 'zh' => '退出登录'],
        'rate_limited' => ['en' => 'Request limit reached', 'zh' => '请求次数超限'],
        'access_denied' => ['en' => 'Permission denied', 'zh' => '权限不足'],
        'email_verified' => ['en' => 'Email verification', 'zh' => '邮箱验证'],
        'password_reset' => ['en' => 'Password reset', 'zh' => '重置密码'],
        'user_created' => ['en' => 'Account created', 'zh' => '创建账号'],
        'user_enabled' => ['en' => 'Account enabled', 'zh' => '启用账号'],
        'user_disabled' => ['en' => 'Account disabled', 'zh' => '停用账号'],
        'user_deleted' => ['en' => 'Account deleted', 'zh' => '删除账号'],
        'role_changed' => ['en' => 'Role changed', 'zh' => '修改角色'],
        'email_changed' => ['en' => 'Email changed', 'zh' => '修改邮箱'],
        'password_changed' => ['en' => 'Password changed by admin', 'zh' => '管理员修改密码'],
        'department_changed' => ['en' => 'Department changed', 'zh' => '修改所属部门'],
        'logs_exported' => ['en' => 'Security log export', 'zh' => '导出安全日志'],
        'queue_failed' => ['en' => 'Queue job failed', 'zh' => '队列任务失败'],
    ];

    public const RESULTS = [
        'success' => ['en' => 'Success', 'zh' => '成功'],
        'failed' => ['en' => 'Failed', 'zh' => '失败'],
        'blocked' => ['en' => 'Blocked', 'zh' => '已拦截'],
    ];

    /** Only explicit fields. Never persist the request body, URL, headers or exception text. */
    public static function record(
        ?Request $request,
        string $action,
        string $result = 'success',
        ?User $actor = null,
        ?User $target = null,
        ?string $previousRole = null,
    ): void {
        if (! isset(self::ACTIONS[$action], self::RESULTS[$result])) {
            throw new \InvalidArgumentException('Unknown security log event.');
        }

        try {
            self::query()->insert([
                'created_at' => now(),
                'action' => $action,
                'result' => $result,
                'ip_address' => $request?->ip(),
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name,
                'target_id' => $target?->id,
                'target_name' => $target?->name,
                'previous_role' => $previousRole,
                'new_role' => $previousRole !== null ? $target?->role : null,
            ]);
        } catch (QueryException) {
            // An unavailable audit table must not prevent logout or leak the query.
            Log::error('Security log write failed', ['action' => $action, 'result' => $result]);
        }
    }
}
