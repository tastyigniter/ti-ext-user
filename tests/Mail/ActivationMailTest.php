<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Mail;

use Igniter\System\Classes\MailManager;
use Igniter\System\Models\MailTemplate;

it('greets by full name in the plain text part of the activation mail', function(): void {
    $template = new MailTemplate;
    $template->code = 'igniter.user::mail.activation';
    $template->fillFromView();

    $text = resolve(MailManager::class)->renderText($template->plain_body, [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'site_name' => 'Site',
        'account_activation_link' => 'http://localhost/activate',
    ])->toHtml();

    expect($text)->toContain('Hi Jane Doe,');
});
