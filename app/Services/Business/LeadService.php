<?php

namespace App\Services\Business;

use App\Enums\LeadSource;
use App\Enums\LeadStage;
use App\Events\LeadsChanged;
use App\Exceptions\ActionNotAllowed;
use App\Models\ChatConversation;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\ContactMessage;
use App\Models\Lead;
use App\Models\Quote;
use App\Realtime\Realtime;
use App\Support\ActivityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeadService
{
    public function __construct(protected ProjectService $projects, protected Notifier $notifier) {}

    /** Lead otomatis dari live chat (tidak dobel bila sudah ada lead aktif dengan email sama). */
    public function fromChat(ChatConversation $conversation, ?string $firstMessage = null): Lead
    {
        return $this->capture([
            'name' => $conversation->name,
            'email' => $conversation->email,
            'source' => LeadSource::Chat,
            'chat_conversation_id' => $conversation->id,
            'notes' => $firstMessage ? Str::limit($firstMessage, 1000) : null,
        ], 'Lead masuk dari live chat');
    }

    public function fromContact(ContactMessage $message): Lead
    {
        return $this->capture([
            'name' => $message->name,
            'email' => $message->email,
            'phone' => $message->phone,
            'source' => LeadSource::Contact,
            'contact_message_id' => $message->id,
            'service' => $message->subject ? Str::limit($message->subject, 100, '') : null,
            'notes' => Str::limit($message->message, 1000),
        ], 'Lead masuk dari form kontak');
    }

    protected function capture(array $attributes, string $description): Lead
    {
        $email = Str::lower(trim((string) $attributes['email']));

        $existing = Lead::query()->open()->where('email', $email)->latest('id')->first();

        if ($existing) {
            // Lengkapi tautan yang belum ada, tanpa menimpa data yang sudah diisi tim.
            $existing->fill(array_filter([
                'chat_conversation_id' => $existing->chat_conversation_id ? null : ($attributes['chat_conversation_id'] ?? null),
                'contact_message_id' => $existing->contact_message_id ? null : ($attributes['contact_message_id'] ?? null),
                'phone' => $existing->phone ? null : ($attributes['phone'] ?? null),
            ]))->save();

            ActivityLog::lead($existing, 'lead.touch', $description.' (lead yang sama)');
            Realtime::defer(new LeadsChanged($existing->id), 'leads');

            return $existing;
        }

        $lead = Lead::query()->create($attributes + [
            'email' => $email,
            'stage' => LeadStage::New,
            'sort_order' => 0,
        ]);

        ActivityLog::lead($lead, 'lead.created', $description);
        Realtime::defer(new LeadsChanged($lead->id, "Lead baru: {$lead->name}"), 'leads');

        return $lead;
    }

    public function create(array $data): Lead
    {
        $lead = Lead::query()->create($data + ['stage' => LeadStage::New, 'sort_order' => 0]);
        ActivityLog::lead($lead, 'lead.created', 'Lead ditambahkan manual');
        Realtime::defer(new LeadsChanged($lead->id), 'leads');

        return $lead;
    }

    public function update(Lead $lead, array $data): Lead
    {
        $oldStage = $lead->stage;
        $lead->fill($data);

        if ($lead->isDirty('stage')) {
            $lead->won_at = $lead->stage === LeadStage::Won ? ($lead->won_at ?? now()) : null;
            $lead->lost_at = $lead->stage === LeadStage::Lost ? ($lead->lost_at ?? now()) : null;
        }

        $lead->save();

        if ($oldStage !== $lead->stage) {
            ActivityLog::lead($lead, 'lead.stage', "Tahap: {$oldStage->label()} → {$lead->stage->label()}");
        }

        Realtime::defer(new LeadsChanged($lead->id), 'leads');

        return $lead;
    }

    /** Pindah tahap + urutan (dari drag & drop kanban). */
    public function move(Lead $lead, LeadStage $stage, array $orderedIds): void
    {
        DB::transaction(function () use ($lead, $stage, $orderedIds) {
            if ($lead->stage !== $stage) {
                $this->update($lead, ['stage' => $stage]);
            }

            foreach (array_values($orderedIds) as $index => $id) {
                Lead::query()->whereKey($id)->where('stage', $stage->value)->update(['sort_order' => $index]);
            }
        });

        Realtime::defer(new LeadsChanged($lead->id), 'leads');
    }

    /**
     * DEAL: buat/pakai klien (berdasarkan email) + project baru, tandai lead "Deal",
     * lalu kirim email undangan portal (selalu dikirim, walau klien sedang online).
     *
     * @return array{0: Client, 1: ClientProject}
     */
    public function convert(Lead $lead, array $clientData, array $projectData, bool $withTemplate): array
    {
        [$client, $project, $isNewClient] = DB::transaction(function () use ($lead, $clientData, $projectData, $withTemplate) {
            // Dikunci & dicek di dalam transaksi: klik "Deal" dua kali tidak membuat project ganda.
            $locked = Lead::query()->whereKey($lead->id)->lockForUpdate()->first(['id', 'stage', 'client_project_id']);
            if ($locked->stage === LeadStage::Won && $locked->client_project_id) {
                throw new ActionNotAllowed('Lead ini sudah dikonversi menjadi project. Muat ulang halaman untuk melihatnya.');
            }

            $email = Str::lower(trim($clientData['email']));
            $client = Client::query()->where('email', $email)->first();
            if (! $client && Client::onlyTrashed()->where('email', $email)->exists()) {
                throw new ActionNotAllowed("Klien dengan email {$email} ada di Tempat sampah. Minta founder memulihkannya (Pengaturan → Tempat sampah), lalu klik Deal lagi.");
            }
            $isNewClient = ! $client;

            if (! $client) {
                $client = Client::query()->create([
                    'name' => $clientData['name'],
                    'email' => $email,
                    'company' => $clientData['company'] ?? null,
                    'phone' => $clientData['phone'] ?? null,
                    'locale' => $clientData['locale'] ?? 'id',
                ]);
            }

            $project = $this->projects->create($client, $projectData, $lead, $withTemplate);

            $lead->forceFill([
                'client_id' => $client->id,
                'client_project_id' => $project->id,
            ])->save();

            // Penawaran yang dibuat saat masih lead ikut pindah ke klien & project baru — termasuk
            // penawaran lama yang belum tersambung ke lead mana pun tapi emailnya sama.
            Quote::query()->whereNull('client_id')
                ->where(fn ($q) => $q->where('lead_id', $lead->id)
                    ->orWhere(fn ($w) => $w->whereNull('lead_id')->whereRaw('lower(recipient_email) = ?', [Str::lower((string) $lead->email)])))
                ->update(['lead_id' => $lead->id, 'client_id' => $client->id, 'client_project_id' => $project->id]);
            $this->update($lead, ['stage' => LeadStage::Won]);

            ActivityLog::lead($lead, 'lead.won', "Deal! Project {$project->code} dibuat untuk {$client->name}", $project);

            return [$client, $project, $isNewClient];
        });

        $this->invite($client, $project, ! $isNewClient && $client->isActivated());

        Realtime::defer(new LeadsChanged($lead->id, "Deal: {$lead->name} → {$project->code}"), 'leads');

        return [$client, $project];
    }

    /** Kirim (ulang) undangan portal. Klien yang sudah aktif cukup diberi tahu project baru. */
    public function invite(Client $client, ClientProject $project, bool $alreadyActive = false): void
    {
        if ($alreadyActive) {
            $this->notifier->client($client, 'new_project', ['project' => $project->title], route('portal.projects.show', $project));

            return;
        }

        $client->forceFill(['invited_at' => now()])->save();
        $this->notifier->client($client, 'invite', ['project' => $project->title], $client->activationUrl());
    }
}
