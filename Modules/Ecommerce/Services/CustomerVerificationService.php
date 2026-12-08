<?php

namespace Modules\Ecommerce\Services;

use App\Models\MailSetting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Modules\Ecommerce\Mail\Verify;

class CustomerVerificationService
{
    use \App\Traits\MailInfo;

    public function send(User $user): void
    {
        $mailSetting = MailSetting::latest()->first();
        if ($mailSetting) {
            $this->setMailInfo($mailSetting);
        }

        Mail::to($user->email)->send(new Verify([
            'user_id' => $user->id,
            'verification_url' => URL::temporarySignedRoute('verify', now()->addDay(), ['id' => $user->id]),
        ]));
    }
}
