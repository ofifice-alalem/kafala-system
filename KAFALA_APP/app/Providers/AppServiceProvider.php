<?php

namespace App\Providers;

use App\Models\AgeBracket;
use App\Models\Alert;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Disbursement;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Orphan;
use App\Models\PaymentMethod;
use App\Models\Receipt;
use App\Models\Role;
use App\Models\Sponsor;
use App\Models\SponsorAccountTransaction;
use App\Models\SponsorBalanceDisposition;
use App\Models\Sponsorship;
use App\Models\SponsorshipAllocation;
use App\Models\SponsorshipRate;
use App\Models\SystemSetting;
use App\Models\User;
use App\Policies\AgeBracketPolicy;
use App\Policies\AlertPolicy;
use App\Policies\AllocationPolicy;
use App\Policies\AttachmentPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\DisbursementPolicy;
use App\Policies\FamilyPolicy;
use App\Policies\GuardianPolicy;
use App\Policies\OrphanPolicy;
use App\Policies\PaymentMethodPolicy;
use App\Policies\ReceiptPolicy;
use App\Policies\RolePolicy;
use App\Policies\SponsorAccountPolicy;
use App\Policies\SponsorPolicy;
use App\Policies\SponsorshipPolicy;
use App\Policies\SponsorshipRatePolicy;
use App\Policies\SystemSettingPolicy;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(SystemSetting::class, SystemSettingPolicy::class);
        Gate::policy(PaymentMethod::class, PaymentMethodPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Family::class, FamilyPolicy::class);
        Gate::policy(Orphan::class, OrphanPolicy::class);
        Gate::policy(Guardian::class, GuardianPolicy::class);
        Gate::policy(AgeBracket::class, AgeBracketPolicy::class);
        Gate::policy(SponsorshipRate::class, SponsorshipRatePolicy::class);
        Gate::policy(Sponsor::class, SponsorPolicy::class);
        Gate::policy(Sponsorship::class, SponsorshipPolicy::class);
        Gate::policy(Alert::class, AlertPolicy::class);
        Gate::policy(Receipt::class, ReceiptPolicy::class);
        Gate::policy(SponsorshipAllocation::class, AllocationPolicy::class);
        Gate::policy(SponsorBalanceDisposition::class, SponsorAccountPolicy::class);
        Gate::policy(SponsorAccountTransaction::class, SponsorAccountPolicy::class);
        Gate::policy(Disbursement::class, DisbursementPolicy::class);
        Gate::policy(Attachment::class, AttachmentPolicy::class);
    }
}
