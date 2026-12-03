<?php

namespace App\Http\Controllers;

use App\Models\Shoot;
use App\Models\User;
use App\Models\WhatsappAutomation;
use App\Models\WhatsappAutomationLog;
use App\Models\WhatsappSetting;
use App\Services\WhatsappAutomation\ShootBookedMessage;
use App\Services\WhatsappAutomation\StaffAlert;
use App\Services\WhatsappSender;
use App\Services\WhatsappTemplateService;
use App\Support\WhatsappServiceWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * /whatsapp-automations: one card per automation (switch, recipients,
 * wording, preview, "send test to me") and the log of what they did,
 * new contacts first. Admin-only, like the WhatsApp connection itself.
 */
class WhatsappAutomationController extends Controller
{
    public function index(Request $request): View
    {
        $automations = collect(array_keys(WhatsappAutomation::DEFINITIONS))
            ->map(fn (string $key) => WhatsappAutomation::for($key));

        $filter = (string) $request->query('log', 'all');
        $logs = WhatsappAutomationLog::query()
            ->when($filter !== 'all' && isset(WhatsappAutomation::DEFINITIONS[$filter]), fn ($q) => $q->where('automation', $filter))
            ->with('shoot:id,title')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('whatsapp-automations.index', [
            'automations' => $automations,
            'people' => User::query()->where('role', '!=', User::ROLE_CLIENT)->orderBy('name')->get(['id', 'name', 'phone', 'role']),
            'logs' => $logs,
            'filter' => $filter,
            'newContacts' => WhatsappAutomationLog::query()->where('automation', WhatsappAutomation::NEW_INBOUND)
                ->where('created_at', '>=', now()->subDays(7))->count(),
            'templates' => $this->templateStatuses(),
            'me' => $request->user(),
            'myWindowOpen' => filled($request->user()->phone) && WhatsappServiceWindow::isOpen((string) $request->user()->phone),
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $automation = $this->automation($key);
        $data = $this->validated($request, $automation);

        $automation->fill($data + ['updated_by_id' => $request->user()->id])->save();

        return redirect()->route('whatsapp-automations.index')->withFragment($key)
            ->with('status', '"'.$automation->definition()['label'].'" saved'.($automation->enabled ? '' : ' — switched off').'.');
    }

    /**
     * Sends what the card currently says (saved or not) to the admin's own
     * phone, with sample values, the same way the real thing would go:
     * message inside their 24h window, template outside it.
     */
    public function test(Request $request, string $key): RedirectResponse
    {
        $automation = $this->automation($key);
        $definition = $automation->definition();
        $automation->fill($this->validated($request, $automation));
        $me = $request->user();
        $back = redirect()->route('whatsapp-automations.index')->withFragment($key);

        if (! $definition['editable']) {
            return $back->with('error', 'This automation sends a fixed approved template; there is nothing to preview.');
        }

        if (blank($me->phone)) {
            return $back->with('error', 'Add your phone number to your profile first — the test goes to you.');
        }

        $sample = $definition['sample'];
        $open = WhatsappServiceWindow::isOpen((string) $me->phone);

        try {
            if ($key === WhatsappAutomation::SHOOT_BOOKED) {
                $labels = $automation->buttonLabels();
                if ($open) {
                    WhatsappSender::make()->sendButtons((string) $me->phone, WhatsappAutomation::render($automation->messageText(), $sample),
                        array_map(fn ($l, $i) => ['id' => "test:{$i}", 'title' => $l], $labels, array_keys($labels)));
                } else {
                    WhatsappSender::make()->sendTemplate((string) $me->phone, WhatsappAutomation::TEMPLATE_SHOOT_BOOKED,
                        bodyParameters: ShootBookedMessage::templateParameters($sample), quickReplyPayloads: ['test:0', 'test:1', 'test:2']);
                }
                $lines = [$open ? 'Sent as a message with buttons.' : 'Your 24h window is closed, so the approved template '.WhatsappAutomation::TEMPLATE_SHOOT_BOOKED.' was sent (fixed wording).'];
                $ok = 1;
                $failed = 0;
            } else {
                $template = $key === WhatsappAutomation::SHOOT_REACHED
                    ? [Shoot::WHATSAPP_TEMPLATE_REACHED, [$sample['crew'], $sample['shoot'], $sample['location'], $sample['time']]]
                    : null;
                $result = StaffAlert::send(collect([$me]), WhatsappAutomation::render($automation->messageText(), $sample), $template);
                $lines = $result['actions'];
                $ok = $result['ok'];
                $failed = $result['failed'];
            }
        } catch (Throwable $e) {
            $lines = ['Failed: '.$e->getMessage()];
            $ok = 0;
            $failed = 1;
        }

        WhatsappAutomationLog::create([
            'automation' => $key,
            'outcome' => $failed ? WhatsappAutomationLog::OUTCOME_FAILED : WhatsappAutomationLog::OUTCOME_TEST,
            'wa_id' => WhatsappSender::normalise((string) $me->phone),
            'contact_name' => $me->name.' (test)',
            'actions' => $lines,
        ]);

        $message = implode(' ', $lines).($ok ? ' "Sent" means WhatsApp accepted it — check your phone.' : '');

        return $back->with($ok ? 'status' : 'error', 'Test: '.$message);
    }

    private function automation(string $key): WhatsappAutomation
    {
        abort_unless(isset(WhatsappAutomation::DEFINITIONS[$key]), 404);

        return WhatsappAutomation::for($key);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, WhatsappAutomation $automation): array
    {
        $definition = $automation->definition();

        $rules = [
            'enabled' => ['boolean'],
            'recipients' => ['array'],
            'recipients.users' => ['array'],
            'recipients.users.*' => ['integer', Rule::exists('users', 'id')],
            'message' => [$definition['editable'] ? 'required' : 'nullable', 'string', 'max:1000'],
            'options' => ['array', 'max:3'],
            'options.*' => ['nullable', 'string', 'max:20'],
            'reply' => ['nullable', 'string', 'max:1000'],
            'reply_enabled' => ['boolean'],
        ];

        foreach ($definition['kinds'] as $kind) {
            if ($kind !== 'users') {
                $rules["recipients.{$kind}"] = ['boolean'];
            }
        }

        $request->validate($rules);

        $recipients = [];
        foreach ($definition['kinds'] as $kind) {
            $recipients[$kind] = $kind === 'users'
                ? array_values(array_unique(array_map('intval', (array) $request->input('recipients.users', []))))
                : $request->boolean("recipients.{$kind}");
        }

        $data = [
            'enabled' => $request->boolean('enabled'),
            'recipients' => $recipients,
        ];

        if ($definition['editable']) {
            $data['message'] = (string) $request->input('message');
        }

        if (array_key_exists('options', $definition)) {
            $options = array_values(array_filter(array_map('trim', (array) $request->input('options', [])), 'strlen'));
            $data['options'] = $options ?: $definition['options'];
        }

        if (array_key_exists('reply', $definition)) {
            $data['reply'] = $request->input('reply');
            $data['reply_enabled'] = $request->boolean('reply_enabled');
        }

        return $data;
    }

    /**
     * Meta's verdict on each template these automations fall back to, so a
     * card can say "pending approval" instead of the admin finding out from
     * a silent phone. Null when it cannot be asked (not configured, offline).
     *
     * @return array<string, string>|null
     */
    private function templateStatuses(): ?array
    {
        if (blank(WhatsappSetting::current()->business_account_id)) {
            return null;
        }

        try {
            return collect(WhatsappTemplateService::make()->list(false))
                ->mapWithKeys(fn (array $t) => [(string) ($t['name'] ?? '') => (string) ($t['status'] ?? 'UNKNOWN')])
                ->all();
        } catch (Throwable) {
            return null;
        }
    }
}
