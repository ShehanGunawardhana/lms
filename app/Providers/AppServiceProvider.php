<?php

namespace App\Providers;

use App\Contracts\SmsChannelInterface;
use App\Contracts\WebPushChannelInterface;
use App\Contracts\WhatsAppChannelInterface;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\ChatMessage;
use App\Models\ChatReport;
use App\Models\ChatThread;
use App\Models\Discount;
use App\Models\LearningMaterial;
use App\Models\LiveQuizRun;
use App\Models\NotificationTemplate;
use App\Models\Payment;
use App\Models\PrintRecord;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Receipt;
use App\Models\ReprintRequest;
use App\Models\ScanLog;
use App\Models\Student;
use App\Policies\AnnouncementPolicy;
use App\Policies\AssignmentPolicy;
use App\Policies\AssignmentSubmissionPolicy;
use App\Policies\AttendanceRecordPolicy;
use App\Policies\ChatMessagePolicy;
use App\Policies\ChatReportPolicy;
use App\Policies\ChatThreadPolicy;
use App\Policies\DiscountPolicy;
use App\Policies\LearningMaterialPolicy;
use App\Policies\LiveQuizRunPolicy;
use App\Policies\NotificationTemplatePolicy;
use App\Policies\PaymentPolicy;
use App\Policies\PrintRecordPolicy;
use App\Policies\QuestionPolicy;
use App\Policies\QuizAttemptPolicy;
use App\Policies\QuizPolicy;
use App\Policies\ReceiptPolicy;
use App\Policies\ReprintRequestPolicy;
use App\Policies\ScanLogPolicy;
use App\Policies\StudentPolicy;
use App\Services\InstitutionContext;
use App\Services\Notifications\Channels\LogSmsChannel;
use App\Services\Notifications\Channels\LogWhatsAppChannel;
use App\Services\Notifications\Channels\VapidWebPushChannel;
use App\Services\SettingsService;
use App\Support\Security\PortalTwoFactorProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(InstitutionContext::class);
        $this->app->singleton(SettingsService::class);
        $this->app->bind(SmsChannelInterface::class, LogSmsChannel::class);
        $this->app->bind(WhatsAppChannelInterface::class, LogWhatsAppChannel::class);
        $this->app->bind(WebPushChannelInterface::class, VapidWebPushChannel::class);

        $this->app->singleton(TwoFactorAuthenticationProvider::class, function ($app) {
            return new PortalTwoFactorProvider(
                $app->make(Google2FA::class),
                $app->make(Repository::class)
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(Assignment::class, AssignmentPolicy::class);
        Gate::policy(AssignmentSubmission::class, AssignmentSubmissionPolicy::class);
        Gate::policy(Question::class, QuestionPolicy::class);
        Gate::policy(Quiz::class, QuizPolicy::class);
        Gate::policy(QuizAttempt::class, QuizAttemptPolicy::class);
        Gate::policy(AttendanceRecord::class, AttendanceRecordPolicy::class);
        Gate::policy(ChatThread::class, ChatThreadPolicy::class);
        Gate::policy(ChatMessage::class, ChatMessagePolicy::class);
        Gate::policy(ChatReport::class, ChatReportPolicy::class);
        Gate::policy(Discount::class, DiscountPolicy::class);
        Gate::policy(LearningMaterial::class, LearningMaterialPolicy::class);
        Gate::policy(LiveQuizRun::class, LiveQuizRunPolicy::class);
        Gate::policy(NotificationTemplate::class, NotificationTemplatePolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(PrintRecord::class, PrintRecordPolicy::class);
        Gate::policy(Receipt::class, ReceiptPolicy::class);
        Gate::policy(ReprintRequest::class, ReprintRequestPolicy::class);
        Gate::policy(ScanLog::class, ScanLogPolicy::class);

        // Rate limiting for sensitive endpoints (§14, T-8.3, T-16.2)
        RateLimiter::for('attendance-scan', function (Request $request) {
            $maxPerMinute = (int) portal_setting('attendance.scan_rate_limit_per_min', 120);
            $user = $request->user();
            $key = ($user !== null ? (string) $user->id : 'guest').'|'.$request->ip();

            return Limit::perMinute(max(1, $maxPerMinute))->by($key);
        });

        RateLimiter::for('phone-verification', function (Request $request) {
            $user = $request->user();
            $key = ($user !== null ? (string) $user->id : 'guest').'|'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('public-submissions', function (Request $request) {
            return Limit::perMinute(30)->by((string) $request->ip());
        });

        RateLimiter::for('file-uploads', function (Request $request) {
            $user = $request->user();
            $key = ($user !== null ? (string) $user->id : 'guest').'|'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('file-downloads', function (Request $request) {
            $user = $request->user();
            $key = ($user !== null ? (string) $user->id : 'guest').'|'.$request->ip();

            return Limit::perMinute(120)->by($key);
        });
    }
}
