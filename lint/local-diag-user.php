<?php
// Local-only verification helper: seeds the two new permissions and creates a throwaway
// admin user with a random password. The user is deleted by lint/local-diag-cleanup.php.
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

$permissions = ['عرض قسم التشخيص', 'أخطاء البوابة'];
foreach ($permissions as $name) {
    Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
}
app(PermissionRegistrar::class)->forgetCachedPermissions();

$email = 'diag-verify@local.test';
$password = bin2hex(random_bytes(8));

$user = User::where('email', $email)->first();
if ($user === null) {
    $user = User::create([
        'name' => 'تحقق محلي',
        'email' => $email,
        'password' => Hash::make($password),
        'role' => 'admin',
    ]);
} else {
    $user->password = Hash::make($password);
    $user->role = 'admin';
    $user->save();
}
$user->syncPermissions($permissions);

echo "email={$email}\n";
echo "password={$password}\n";
echo 'permissions='.$user->getDirectPermissions()->pluck('name')->implode('|')."\n";
