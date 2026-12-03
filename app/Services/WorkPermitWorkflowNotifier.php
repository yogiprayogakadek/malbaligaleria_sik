<?php

namespace App\Services;

use App\Events\WorkPermitWorkflowUpdated;
use App\Models\PermitNotification;
use App\Models\User;
use App\Models\WorkPermit;
use App\Notifications\WorkPermitApplicantMail;
use App\Notifications\WorkPermitWorkflowPush;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class WorkPermitWorkflowNotifier
{
    public function __construct(private WhatsappNotificationDispatcher $whatsapp) {}

    public function notifyApplicant(WorkPermit $permit, string $title, string $body, bool $sendEmail = false): void
    {
        $this->notifyApplicantChannels($permit, $title, $body, $sendEmail);

        $latestLogId = $permit->statusLogs()->latest('id')->value('id') ?? $permit->updated_at?->timestamp ?? now()->timestamp;
        $this->whatsapp->workApplicant($permit, 'status_'.$permit->status.'_'.$latestLogId, $title, $body);
    }

    public function notifyApplicantOnly(WorkPermit $permit, string $title, string $body, bool $sendEmail = false): void
    {
        $this->notifyApplicantChannels($permit, $title, $body, $sendEmail);

        $latestLogId = $permit->statusLogs()->latest('id')->value('id') ?? $permit->updated_at?->timestamp ?? now()->timestamp;
        $this->whatsapp->workApplicant($permit, 'status_'.$permit->status.'_'.$latestLogId, $title, $body);
    }

    public function notifyStaffWhatsapp(WorkPermit $permit, string $event, string $title, string $body): void
    {
        $this->whatsapp->workStaff($permit, $event, $title, $body);
    }

    public function notifyMepAfterPaymentVerification(WorkPermit $permit, string $verifiedBy): void
    {
        $title = 'Deposit Terverifikasi, Menunggu Engineering';
        $body = "{$verifiedBy} telah memverifikasi deposit {$permit->permit_number}. Buka permohonan untuk memberikan keputusan akhir.";
        $logId = $permit->statusLogs()->where('to_status', 'mep_final_review')->latest('id')->value('id');

        $this->notifyDivision($permit, 'MEP', $title, $body, 'work', WorkPermit::needsMepAction()->count(), false);
        $this->whatsapp->workStaff($permit, 'payment_verified_'.$logId, $title, $body, includeObservers: false);
    }

    private function notifyApplicantChannels(WorkPermit $permit, string $title, string $body, bool $sendEmail): void
    {
        if ($permit->user_id) {
            PermitNotification::create([
                'user_id' => $permit->user_id,
                'work_permit_id' => $permit->id,
                'type' => 'workflow_update',
                'title' => $title,
                'body' => $body,
            ]);
        }

        if ($sendEmail && $permit->applicant_email) {
            Notification::route('mail', [$permit->applicant_email => $permit->applicant_name])
                ->notify(new WorkPermitApplicantMail($permit, $title, $body));
        }
    }

    public function notifyDivision(
        WorkPermit $permit,
        string $division,
        string $title,
        string $body,
        string $category,
        int $pendingCount,
        bool $includeAdmins = true,
        ?string $whatsappEvent = null,
    ): void {
        User::query()
            ->where('is_active', true)
            ->where(function ($query) use ($division, $includeAdmins): void {
                $query->where(function ($validatorQuery) use ($division): void {
                    $validatorQuery->validatorForDivision($division);
                });
                if ($includeAdmins) {
                    $query->orWhere('role', 'admin');
                }
            })
            ->get()
            ->each(function (User $recipient) use ($permit, $division, $title, $body, $category, $pendingCount): void {
                $notification = PermitNotification::create([
                    'user_id' => $recipient->id,
                    'work_permit_id' => $permit->id,
                    'workspace_division' => $division,
                    'type' => 'workflow_update',
                    'title' => $title,
                    'body' => $body,
                ]);

                try {
                    WorkPermitWorkflowUpdated::dispatch($notification, $category, $pendingCount);
                } catch (Throwable $exception) {
                    Log::warning('Notifikasi realtime workflow izin kerja gagal dikirim.', [
                        'work_permit_id' => $permit->id,
                        'recipient_id' => $recipient->id,
                        'exception' => $exception->getMessage(),
                    ]);
                }

                try {
                    $recipient->notify(new WorkPermitWorkflowPush($permit, $title, $body, $division));
                } catch (Throwable $exception) {
                    Log::warning('Push workflow izin kerja gagal dimasukkan ke antrean.', [
                        'work_permit_id' => $permit->id,
                        'recipient_id' => $recipient->id,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            });

        if ($whatsappEvent !== null) {
            $this->whatsapp->workStaff($permit, $whatsappEvent, $title, $body, includeObservers: false, division: $division);
        }
    }
}
