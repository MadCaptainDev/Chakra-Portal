<?php

namespace App\Services;

use App\Models\WhatsappSetting;
use App\Models\WhatsappWebhookEvent;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sending, which is the half the webhook does not do.
 *
 * Two ways out, and which one is legal depends entirely on timing:
 *
 * - sendTemplate() works at any time, but only with a template Meta has already
 *   approved.
 * - sendText() is free-form and only works inside the 24-hour customer service
 *   window -- that is, within a day of that person last messaging the studio.
 *   Outside it Meta rejects the call, and no amount of retrying changes that.
 *
 * This is not our rule and cannot be worked around; the first message to
 * somebody who has never written to us is always a template.
 */
class WhatsappSender
{
    public function __construct(private readonly WhatsappSetting $settings) {}

    public static function make(): self
    {
        return new self(WhatsappSetting::current());
    }

    /**
     * Send an approved template. This is the one that works cold.
     *
     * @param  array<int, string>  $bodyParameters  fills the BODY component's {{1}}, {{2}} ... in order
     * @param  string|null  $buttonUrlParameter  fills a dynamic URL button's {{1}} -- the one path
     *                                            segment Meta allows after the button's static base URL
     *                                            (see WhatsappTemplateService::create()'s `buttons` option).
     *                                            Assumed to be the template's first (index 0) button.
     * @return array{wamid: string|null, response: array<string, mixed>}
     */
    public function sendTemplate(
        string $to,
        string $template,
        string $language = 'en_US',
        array $bodyParameters = [],
        ?string $buttonUrlParameter = null,
        array $quickReplyPayloads = [],
    ): array {
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => self::normalise($to),
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $language],
            ],
        ];

        $components = [];

        if ($bodyParameters !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    fn (string $text) => ['type' => 'text', 'text' => $text],
                    $bodyParameters
                ),
            ];
        }

        if ($buttonUrlParameter !== null) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [['type' => 'text', 'text' => $buttonUrlParameter]],
            ];
        }

        // A QUICK_REPLY button's payload comes back on the webhook when it is
        // tapped (message type "button", button.payload) -- the only way to
        // know which shoot a tapped "Confirm" was about.
        foreach (array_values($quickReplyPayloads) as $index => $replyPayload) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => (string) $index,
                'parameters' => [['type' => 'payload', 'payload' => $replyPayload]],
            ];
        }

        if ($components !== []) {
            $payload['template']['components'] = $components;
        }

        // What the recipient actually read, so the inbox shows the message
        // rather than the template's name.
        $summary = WhatsappTemplateService::render($template, $bodyParameters)
            ?? sprintf('[template: %s]', self::humanizeTemplateName($template));

        return $this->send($payload, summary: $summary);
    }

    /**
     * The raw Meta template name, made fit for the inbox rather than the API
     * call -- Meta's own naming rules force snake_case, and a name that was
     * ever resubmitted after a rejection typically carries a "_v2"-style
     * suffix nobody outside this app has any reason to see (see
     * Invoice::WHATSAPP_TEMPLATE's own doc block for why invoice_ready
     * became invoice_ready_v2). Display only -- the literal string sent to
     * Meta is untouched; this never runs anywhere near the actual payload.
     */
    private static function humanizeTemplateName(string $template): string
    {
        $name = preg_replace('/_v\d+$/i', '', $template) ?? $template;

        return str($name)->replace(['_', '-'], ' ')->title()->toString();
    }

    /**
     * Send free text. Only reaches someone who messaged us in the last 24 hours.
     *
     * @return array{wamid: string|null, response: array<string, mixed>}
     */
    public function sendText(string $to, string $body): array
    {
        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => self::normalise($to),
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $body],
        ], summary: $body);
    }

    /**
     * Send an interactive list ("Select Option" green button opening a
     * tappable menu of rows) -- free-form like sendText(), so the same
     * 24-hour window applies: this only reaches someone who has messaged
     * the studio recently, or is replying inside a flow that started that
     * way (see SendListNode's own doc block for the flow-builder contract).
     *
     * Two different postures on bad input, deliberately:
     * - Structural problems (no rows, too many, a blank id/title/button)
     *   throw. Meta would refuse the call anyway, and a node handler
     *   throwing is already handled cleanly (FlowEngine marks the session
     *   failed with the reason intact) -- there is nothing to send instead.
     * - Length overruns are clamped, not thrown. $body and each row's
     *   title/description can carry {{variable}} interpolation resolved by
     *   the caller *before* this method ever sees them, so one particular
     *   client's long name pushing a body past 1024 chars is a per-send
     *   accident, not a configuration mistake -- that client should still
     *   get a working (if slightly clipped) menu rather than nothing.
     *   Hard length validation belongs at save time instead, where an
     *   admin editing the flow can actually see and fix it (see
     *   DrawflowGraphTranslator::castListRows()).
     *
     * @param  array<int, array{id: string, title: string, description?: string}>  $rows
     * @return array{wamid: string|null, response: array<string, mixed>}
     */
    public function sendInteractiveList(
        string $to,
        string $body,
        array $rows,
        string $buttonLabel = 'Select Option',
        ?string $header = null,
        ?string $footer = null,
        ?string $sectionTitle = null,
    ): array {
        if ($rows === []) {
            throw new RuntimeException('A list message needs at least one option.');
        }

        if (count($rows) > 10) {
            throw new RuntimeException('A list message can offer at most 10 options (got '.count($rows).').');
        }

        $buttonLabel = trim($buttonLabel) ?: 'Select Option';

        $formattedRows = array_map(function (array $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $title = trim((string) ($row['title'] ?? ''));

            if ($id === '' || $title === '') {
                throw new RuntimeException('Every list option needs both an id and a title.');
            }

            $formatted = [
                'id' => $id,
                'title' => self::clamp($title, 24),
            ];

            $description = trim((string) ($row['description'] ?? ''));

            if ($description !== '') {
                $formatted['description'] = self::clamp($description, 72);
            }

            return $formatted;
        }, $rows);

        $section = ['rows' => $formattedRows];

        if (filled($sectionTitle)) {
            $section['title'] = self::clamp($sectionTitle, 24);
        }

        $interactive = [
            'type' => 'list',
            'body' => ['text' => self::clamp($body, 1024)],
            'action' => [
                'button' => self::clamp($buttonLabel, 20),
                'sections' => [$section],
            ],
        ];

        if (filled($header)) {
            $interactive['header'] = ['type' => 'text', 'text' => self::clamp($header, 60)];
        }

        if (filled($footer)) {
            $interactive['footer'] = ['text' => self::clamp($footer, 60)];
        }

        // The staff-facing inbox thread (whatsapp-crm/inbox/show.blade.php)
        // renders only message.summary -- without the options folded in
        // here, an outgoing list would show as a bare prompt with no visible
        // menu, which is the one thing that actually matters about it.
        $summary = $body."\n\n[List: ".implode(', ', array_column($formattedRows, 'title')).']';

        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => self::normalise($to),
            'type' => 'interactive',
            'interactive' => $interactive,
        ], summary: $summary);
    }

    /**
     * Up to three tappable reply buttons under a message. Free-form, so the
     * 24-hour window applies exactly as for sendText(). Each button's id
     * comes back on the webhook as interactive.button_reply.id.
     *
     * @param  array<int, array{id: string, title: string}>  $buttons
     * @return array{wamid: string|null, response: array<string, mixed>}
     */
    public function sendButtons(string $to, string $body, array $buttons): array
    {
        $buttons = array_slice(array_values(array_filter(
            $buttons,
            fn ($b) => filled($b['id'] ?? null) && filled(trim((string) ($b['title'] ?? '')))
        )), 0, 3);

        if ($buttons === []) {
            return $this->sendText($to, $body);
        }

        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => self::normalise($to),
            'type' => 'interactive',
            'interactive' => [
                'type' => 'button',
                'body' => ['text' => self::clamp($body, 1024)],
                'action' => ['buttons' => array_map(fn ($b) => [
                    'type' => 'reply',
                    'reply' => ['id' => self::clamp((string) $b['id'], 256), 'title' => self::clamp(trim((string) $b['title']), 20)],
                ], $buttons)],
            ],
        ], summary: $body."\n\n[Buttons: ".implode(', ', array_map(fn ($b) => trim((string) $b['title']), $buttons)).']');
    }

    /**
     * Truncates to Meta's field limit rather than rejecting -- see
     * sendInteractiveList()'s own doc block for why.
     */
    private static function clamp(string $value, int $max): string
    {
        return mb_substr($value, 0, $max);
    }

    /**
     * Sends a file (a monthly report PDF, so far the only caller) as a
     * WhatsApp document message. Free-form, same 24-hour customer-service
     * window as sendText()/sendInteractiveList() -- a `document` message is
     * not a template and Meta applies the identical rule.
     *
     * Two Graph calls under one method on purpose: Meta requires the file
     * uploaded to its media endpoint first (WhatsappGraph::uploadMedia())
     * before a message can reference it by id -- there is no single-call
     * "attach and send". A caller wanting to know is one method away from
     * either half instead of two.
     *
     * @return array{wamid: string|null, response: array<string, mixed>}
     */
    public function sendDocument(string $to, string $contents, string $filename, ?string $caption = null): array
    {
        $graph = new WhatsappGraph($this->settings);
        $mediaId = $graph->uploadMedia(
            $this->settings->phone_number_id.'/media',
            $contents,
            $filename,
            'application/pdf',
        );

        $document = ['id' => $mediaId, 'filename' => $filename];

        if (filled($caption)) {
            $document['caption'] = $caption;
        }

        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => self::normalise($to),
            'type' => 'document',
            'document' => $document,
        ], summary: '[document: '.$filename.']'.(filled($caption) ? ' '.$caption : ''));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{wamid: string|null, response: array<string, mixed>}
     */
    private function send(array $payload, string $summary): array
    {
        if (! $this->settings->canSend()) {
            throw new RuntimeException(
                'WhatsApp sending is not configured: set the access token and phone number ID in Settings -> WhatsApp.'
            );
        }

        // The HTTP call, the token and the error handling all live in
        // WhatsappGraph, so a Meta error reads the same however it was reached.
        $response = (new WhatsappGraph($this->settings))
            ->post($this->settings->phone_number_id.'/messages', $payload);

        $wamid = data_get($response, 'messages.0.id');

        Log::info('WhatsApp message sent.', ['to' => $payload['to'], 'wamid' => $wamid]);

        /*
         * Recorded in the same log the webhook writes to, so the message and the
         * sent/delivered/read events that follow it sit together under one
         * wamid. A sent message that only exists in a log file cannot be
         * reconciled with the statuses that arrive minutes later.
         */
        $this->record($payload, $wamid, $summary);

        return ['wamid' => $wamid, 'response' => $response];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function record(array $payload, ?string $wamid, string $summary): void
    {
        try {
            WhatsappWebhookEvent::recordOutgoing(
                to: $payload['to'],
                wamid: $wamid,
                messageType: $payload['type'],
                summary: $summary,
                payload: $payload,
            );
        } catch (\Throwable $e) {
            // The message is already gone; failing to file it must not turn a
            // successful send into an exception the caller sees as a failure.
            Log::error('WhatsApp message sent but not recorded.', ['error' => $e->getMessage()]);
        }
    }

    /**
     * One person per phone. Two portal accounts can share a number (an owner
     * with an admin login and a personal one), and every staff alert that
     * loops over accounts would otherwise reach that phone twice. Accounts
     * with no phone are dropped -- there is nothing to send them.
     *
     * @template T of \App\Models\User
     * @param  \Illuminate\Support\Collection<int, T>  $users
     * @return \Illuminate\Support\Collection<int, T>
     */
    public static function onePerPhone(\Illuminate\Support\Collection $users): \Illuminate\Support\Collection
    {
        return $users
            ->filter(fn ($user) => filled($user->phone))
            ->unique(fn ($user) => self::normalise((string) $user->phone))
            ->values();
    }

    /**
     * Meta wants digits only, with a country code and no plus, spaces or
     * dashes. A ten-digit Indian mobile typed the way people say it is assumed
     * to be +91 -- getting this wrong is silent, because Meta accepts the call
     * and simply never delivers.
     */
    public static function normalise(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';

        // 0-prefixed Indian mobiles (09876543210) must become 10 digits before +91.
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }

        return $digits;
    }
}
