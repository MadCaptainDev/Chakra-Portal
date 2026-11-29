<?php

namespace App\Http\Controllers;

use App\Models\Enquiry;
use App\Models\InstagramAudit;
use App\Services\Audit\InstagramAuditor;
use App\Services\Audit\StoryCard;
use App\Support\EnquiryAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The free reel audit on the public site. The form is the lead: the enquiry
 * is saved and the studio alerted before any audit work starts, so a failed
 * audit still leaves a lead in the inbox. The audit runs after the response
 * (the scheduler cannot be relied on here) and the report page polls for it.
 */
class FreeAuditController extends Controller
{
    public const BUSINESS_TYPES = [
        'Restaurant / café / sweets', 'Hospital / clinic / doctor', 'Salon / makeup / bridal', 'Jewellery / textiles / fashion',
        'Real estate / builder / architect', 'School / coaching / education', 'Shop / retail', 'Personal brand / creator', 'Other',
    ];

    public function create(Request $request): View
    {
        return view('audit.create', [
            'types' => self::BUSINESS_TYPES,
            // Who shared the story that brought this visitor (see shareLink()).
            'ref' => preg_match('/^[A-Za-z0-9]{6,16}$/', (string) $request->query('ref')) ? $request->query('ref') : null,
        ]);
    }

    /** The story picture, drawn on first ask. ?download=1 saves it instead of showing it. */
    public function story(Request $request, InstagramAudit $audit, StoryCard $card): BinaryFileResponse
    {
        abort_unless($audit->status === InstagramAudit::STATUS_DONE, 404);
        $file = public_path($card->path($audit));
        $name = 'instagram-audit-'.$audit->username.'.jpg';

        return $request->boolean('download')
            ? response()->download($file, $name, ['Content-Type' => 'image/jpeg'])
            : response()->file($file, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** The link a shared story points to: carries who shared it, and is counted as its own campaign. */
    public static function shareLink(InstagramAudit $audit): string
    {
        return route('audit.create', ['ref' => substr($audit->token, 0, 10), 'utm_campaign' => 'audit-story']);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['instagram' => InstagramAudit::handleFrom($request->input('instagram')) ?? $request->input('instagram')]);

        $data = $request->validate([
            'instagram' => ['required', 'regex:/^[a-z0-9._]{1,30}$/'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^[+0-9 ()-]{8,20}$/'],
            'business_type' => ['nullable', Rule::in(self::BUSINESS_TYPES)],
            'ref' => ['nullable', 'regex:/^[A-Za-z0-9]{6,16}$/'],
            // Honeypot: a person never sees it.
            'website' => ['prohibited'],
        ], [
            'instagram.regex' => 'That doesn\'t look like an Instagram handle. Type it like @yourbusiness.',
            'phone.regex' => 'Give a WhatsApp number we can reach, e.g. 98765 43210.',
        ]);

        // Came from somebody's shared audit story: credit it.
        $sharer = filled($data['ref'] ?? null)
            ? InstagramAudit::query()->where('token', 'like', $data['ref'].'%')->value('username')
            : null;

        $enquiry = Enquiry::create([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'project' => 'Free reel audit',
            'message' => "Asked for a free reel audit of @{$data['instagram']}".($data['business_type'] ?? null ? " ({$data['business_type']})" : '').'.',
            'source' => $sharer ? 'audit-share' : 'audit',
            'prompted_by' => $sharer ? "@{$sharer}'s shared audit story" : null,
            'ip_address' => $request->ip(),
        ]);
        EnquiryAlerts::send($enquiry, $enquiry->only(['name', 'email', 'phone', 'project', 'message']));

        $audit = InstagramAudit::create([
            'username' => $data['instagram'],
            'name' => $data['name'],
            'phone' => $data['phone'],
            'business_type' => $data['business_type'] ?? null,
            'enquiry_id' => $enquiry->id,
            'ip_address' => $request->ip(),
        ]);

        $limit = (int) config('studio.audit_daily_limit', 20);
        $today = InstagramAudit::query()->where('created_at', '>=', today())->whereNotNull('started_at')->count();

        if ($today >= $limit) {
            // The lead is in; the studio sends this one by hand.
            $audit->forceFill([
                'status' => InstagramAudit::STATUS_FAILED,
                'error' => 'So many businesses asked for an audit today that we\'ll finish yours by hand. We\'ll send it on WhatsApp within a day.',
                'finished_at' => now(),
            ])->save();
        } else {
            defer(function () use ($audit) {
                @set_time_limit(0);
                @ignore_user_abort(true);
                app(InstagramAuditor::class)->run($audit->fresh());
            });
        }

        return redirect()->route('audit.show', $audit);
    }

    public function show(InstagramAudit $audit): View
    {
        return view('audit.show', [
            'audit' => $audit,
            'whatsapp' => $this->whatsappLink($audit),
            'shareLink' => self::shareLink($audit),
        ]);
    }

    /** What the waiting page polls. */
    public function status(InstagramAudit $audit): JsonResponse
    {
        if ($audit->isStuck()) {
            $audit->forceFill([
                'status' => InstagramAudit::STATUS_FAILED,
                'error' => 'This one took too long on our side. We have your details and will send the audit on WhatsApp shortly.',
                'finished_at' => now(),
            ])->save();
        }

        return response()->json(['status' => $audit->status, 'finished' => $audit->isFinished(), 'ai_pending' => $audit->aiPending()]);
    }

    /** Pre-written, so the visitor's first message opens the WhatsApp conversation. */
    private function whatsappLink(InstagramAudit $audit): ?string
    {
        $number = preg_replace('/\D/', '', (string) config('studio.whatsapp'));
        if ($number === '') {
            return null;
        }

        $text = $audit->status === InstagramAudit::STATUS_DONE
            ? "Hi Chakra! I just got my free reel audit for @{$audit->username} (score {$audit->score}/100). I'd like to talk about the reel ideas."
            : "Hi Chakra! I asked for a free reel audit for @{$audit->username}.";

        return 'https://wa.me/'.$number.'?text='.rawurlencode($text);
    }
}
