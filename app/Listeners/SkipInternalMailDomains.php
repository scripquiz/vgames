<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

class SkipInternalMailDomains
{
    /**
     * Strip recipients on internal domains; cancel the send when none remain.
     */
    public function handle(MessageSending $event): ?bool
    {
        $domains = array_map('strtolower', (array) config('vgames.no_mail_domains', []));

        if ($domains === []) {
            return null;
        }

        $message = $event->message;
        $isInternal = fn (Address $address): bool => in_array(strtolower(substr(strrchr($address->getAddress(), '@') ?: '', 1)), $domains, true);

        $before = count($message->getTo()) + count($message->getCc()) + count($message->getBcc());
        $to = array_values(array_filter($message->getTo(), fn (Address $a): bool => ! $isInternal($a)));
        $cc = array_values(array_filter($message->getCc(), fn (Address $a): bool => ! $isInternal($a)));
        $bcc = array_values(array_filter($message->getBcc(), fn (Address $a): bool => ! $isInternal($a)));
        $after = count($to) + count($cc) + count($bcc);

        if ($after === $before) {
            return null;
        }

        if ($after === 0) {
            return false;
        }

        $message->to(...$to);
        $message->cc(...$cc);
        $message->bcc(...$bcc);

        return null;
    }
}
