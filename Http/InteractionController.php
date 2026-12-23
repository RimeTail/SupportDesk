<?php

namespace Paymenter\Extensions\Others\SupportDesk\Http;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Others\SupportDesk\SupportDesk;

class InteractionController
{
    private const PING = 1;

    private const COMPONENT = 3;

    private const MODAL_SUBMIT = 5;

    private const MAX_AGE_SECONDS = 300;

    public function __invoke(Request $request): JsonResponse
    {
        $desk = new SupportDesk;
        abort_unless(
            $this->isFromDiscord($request, (string) $desk->config('public_key'))
                || $this->isFromBot($request, trim((string) $desk->config('bot_token'))),
            401,
        );

        $type = $request->integer('type');
        if ($type === self::PING) {
            return response()->json(['type' => 1]);
        }

        if (!preg_match('/^ticket:(reply|replyclose|close|reopen):(\d+)$/', (string) $request->input('data.custom_id'), $match)) {
            return $this->notice('This action is not supported.');
        }

        $staff = $desk->staffMember((string) ($request->input('member.user.id') ?? $request->input('user.id')));
        if (!$staff) {
            return $this->notice('Your Discord account is not linked to an admin account that can answer tickets.');
        }

        $ticket = Ticket::find((int) $match[2]);
        if (!$ticket) {
            return $this->notice('This ticket no longer exists.');
        }

        return match (true) {
            $type === self::COMPONENT && in_array($match[1], ['reply', 'replyclose'], true) => $this->replyForm($ticket, $match[1]),
            $type === self::COMPONENT => $this->setStatus($ticket, $staff, $match[1] === 'close' ? 'closed' : 'open'),
            $type === self::MODAL_SUBMIT && in_array($match[1], ['reply', 'replyclose'], true) => $this->reply($request, $ticket, $staff, $match[1] === 'replyclose'),
            default => $this->notice('This action is not supported.'),
        };
    }

    private function isFromDiscord(Request $request, string $publicKey): bool
    {
        $signature = (string) $request->header('X-Signature-Ed25519');
        $timestamp = (string) $request->header('X-Signature-Timestamp');

        if (!preg_match('/^[0-9a-f]{64}$/i', $publicKey)
            || !preg_match('/^[0-9a-f]{128}$/i', $signature)
            || !ctype_digit($timestamp)
            || abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return false;
        }

        return sodium_crypto_sign_verify_detached(
            hex2bin($signature),
            $timestamp . $request->getContent(),
            hex2bin($publicKey),
        );
    }

    private function isFromBot(Request $request, string $botToken): bool
    {
        $signature = (string) $request->header('X-Bot-Signature');
        $timestamp = (string) $request->header('X-Bot-Timestamp');

        if ($botToken === ''
            || !preg_match('/^[0-9a-f]{64}$/', $signature)
            || !ctype_digit($timestamp)
            || abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp . $request->getContent(), $botToken), $signature);
    }

    private function replyForm(Ticket $ticket, string $action): JsonResponse
    {
        return response()->json(['type' => 9, 'data' => [
            'custom_id' => "ticket:{$action}:{$ticket->id}",
            'title' => $action === 'replyclose' ? "Reply and close ticket #{$ticket->id}" : "Reply to ticket #{$ticket->id}",
            'components' => [[
                'type' => 18,
                'label' => 'Message to the customer',
                'component' => [
                    'type' => 4,
                    'custom_id' => 'message',
                    'style' => 2,
                    'min_length' => 1,
                    'max_length' => 4000,
                    'required' => true,
                ],
            ]],
        ]]);
    }

    private function reply(Request $request, Ticket $ticket, User $staff, bool $close): JsonResponse
    {
        $message = trim((string) $request->input('data.components.0.component.value'));
        if ($message === '') {
            return $this->notice('The reply was empty, so nothing was sent.');
        }

        if (Cache::add('supportdesk:interaction:' . $request->input('id'), true, self::MAX_AGE_SECONDS * 2)) {
            Auth::setUser($staff);
            $ticket->messages()->create(['user_id' => $staff->id, 'message' => $message]);
            if ($close) {
                $ticket->refresh()->update(['status' => 'closed']);
            }
        }

        return $this->notice($close ? 'Reply sent and ticket closed.' : 'Reply sent to the customer.');
    }

    private function setStatus(Ticket $ticket, User $staff, string $status): JsonResponse
    {
        Auth::setUser($staff);
        $ticket->update(['status' => $status]);

        return $this->notice($status === 'closed' ? 'Ticket closed.' : 'Ticket reopened.');
    }

    private function notice(string $text): JsonResponse
    {
        return response()->json(['type' => 4, 'data' => ['content' => $text, 'flags' => 64]]);
    }
}
