<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * First-run setup: creates the company settings and the owner account.
 * It never creates products, prices or stock — the shop starts empty on purpose.
 */
class InstallCommand extends Command
{
    protected $signature = 'nexora:install
        {--company= : اسم الشركة}
        {--name= : اسم صاحب الحساب}
        {--email= : البريد}
        {--password= : كلمة السر (تُسأل لو مش موجودة)}
        {--whatsapp= : رقم واتساب صاحب الشركة}';

    protected $description = 'تهيئة أول مرة: بيانات الشركة وحساب صاحب الشركة';

    public function handle(): int
    {
        $company = $this->option('company') ?: $this->ask('اسم الشركة', 'NEXORA Store');
        $name = $this->option('name') ?: $this->ask('اسم صاحب الحساب');
        $email = $this->option('email') ?: $this->ask('البريد الإلكتروني');
        $password = $this->option('password') ?: $this->secret('كلمة السر (٨ حروف على الأقل)');
        $whatsapp = $this->option('whatsapp') ?: $this->ask('رقم واتساب صاحب الشركة (اختياري)', '');

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        Setting::put('company_name', $company);
        Setting::put('whatsapp_owner_number', $whatsapp ?: null);

        User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make($password), 'role' => 'owner', 'is_active' => true],
        );

        $this->info('تم. الشركة: '.$company.' — الحساب: '.$email);
        $this->line('المتجر بيبدأ فاضي: ضيف الأصناف من شاشة «الأصناف» أو من «استيراد»، وبعدها أدخل المخزون.');

        return self::SUCCESS;
    }
}
