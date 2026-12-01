<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\AuthRules;
use App\Support\UserStatus;
use Illuminate\Console\Command;

class SetUserStatus extends Command
{
    /** مثال: php artisan user:status 09123456789 admin */
    protected $signature = 'user:status {phone : شماره موبایل کاربر} {status : user | support | admin}';

    protected $description = 'نقش (status) یک کاربر رو عوض می‌کنه؛ راه ساخت اولین ادمین';

    public function handle(): int
    {
        $status = (string) $this->argument('status');
        if (! UserStatus::isValid($status)) {
            $this->error('status باید یکی از این‌ها باشه: '.implode(', ', UserStatus::ALL));

            return self::FAILURE;
        }

        $phone = AuthRules::normalizePhone((string) $this->argument('phone'));
        $user = User::where('phone', $phone)->first();
        if ($user === null) {
            $this->error("کاربری با شماره {$phone} پیدا نشد.");

            return self::FAILURE;
        }

        // status عمداً توی fillable نیست (جلوی mass-assignment)، پس مستقیم مقدار می‌ذاریم
        $user->status = $status;
        $user->save();

        $this->info("نقش {$phone} شد: {$status}");

        return self::SUCCESS;
    }
}