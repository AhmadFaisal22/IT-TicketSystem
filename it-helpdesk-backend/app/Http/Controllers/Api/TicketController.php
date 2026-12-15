<?php

namespace App\Http\Controllers\Api;

use App\Exports\TicketsExport;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Notifications\TicketCreated;
use App\Notifications\TicketReceived;
use App\Notifications\TicketStatusChanged;
use App\Notifications\TicketAssigned;
use App\Rules\AttachmentTotal;
use App\Rules\TicketAssignee;
use App\Rules\VirusFree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class TicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(array_merge($this->filterRules(), [
            'per_page' => 'nullable|integer|min:1|max:100',
        ]));

        $query = Ticket::with(['creator', 'assignee', 'department'])
            ->orderByDesc('created_at');
        $this->applyFilters($query, $f, $request->user());

        return response()->json($query->paginate((int) ($f['per_page'] ?? 20)));
    }

    public function export(Request $request)
    {
        $f = $request->validate($this->filterRules());

        $query = Ticket::query()->orderByDesc('created_at');
        $this->applyFilters($query, $f, $request->user());

        return Excel::download(new TicketsExport($query), 'tickets.xlsx');
    }

    /** Validation rules for the ticket list/export filters (shared by index + export). */
    private function filterRules(): array
    {
        return [
            'status'        => 'nullable|in:open,in_progress,pending,resolved,closed',
            'priority'      => 'nullable|in:low,medium,high,critical',
            'category'      => 'nullable|string|max:100',
            'department_id' => 'nullable|integer|exists:departments,id',
            'assigned_to'   => 'nullable|integer|exists:users,id',
            'search'        => 'nullable|string|max:255',
            'sla_breached'  => 'nullable|boolean',
            'date_from'     => 'nullable|date',
            'date_to'       => 'nullable|date|after_or_equal:date_from',
        ];
    }

    /** Apply the shared list/export filters (and role-based visibility) to a ticket query. */
    private function applyFilters($query, array $f, User $user): void
    {
        if (!$user->isItStaff()) {
            // Regular users only see their own tickets
            $query->where('created_by', $user->id);
        }

        if (!empty($f['status'])) {
            $query->where('status', $f['status']);
        }
        if (!empty($f['priority'])) {
            $query->where('priority', $f['priority']);
        }
        if (!empty($f['category'])) {
            $query->where('category', $f['category']);
        }
        if (!empty($f['department_id'])) {
            $query->where('department_id', $f['department_id']);
        }
        if (!empty($f['assigned_to'])) {
            $query->where('assigned_to', $f['assigned_to']);
        }
        if (!empty($f['search'])) {
            $search = $f['search'];
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('ticket_number', 'like', "%{$search}%");
            });
        }
        if (!empty($f['sla_breached'])) {
            $query->where(function ($q) {
                $q->where('sla_response_breached', true)
                  ->orWhere('sla_resolution_breached', true);
            });
        }
        if (!empty($f['date_from'])) {
            $query->whereDate('created_at', '>=', $f['date_from']);
        }
        if (!empty($f['date_to'])) {
            $query->whereDate('created_at', '<=', $f['date_to']);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        $departmentRules = ['bail', 'required', 'integer', Rule::exists('departments', 'id')->where('active', true)];
        if (!$actor->isItStaff()) {
            $request->mergeIfMissing(['department_id' => $actor->department_id]);
            $departmentRules[] = Rule::in([$actor->department_id]);
        }

        $data = $request->validate([
            'title'          => 'required|string|max:255',
            'description'    => 'required|string|max:10000',
            'priority'       => 'required|in:low,medium,high,critical',
            'category'       => 'nullable|string|max:100',
            'subcategory'    => 'nullable|string|max:100',
            'department_id'  => $departmentRules,
            'assigned_to'    => ['bail', 'required', 'integer', new TicketAssignee],
            'attachments'    => ['bail', 'nullable', 'array', 'max:5', new AttachmentTotal],
            'attachments.*'  => ['bail', 'file', 'mimes:jpeg,jpg,png,gif,webp,pdf,xlsx,xls,doc,docx', 'max:10240', new VirusFree],
        ]);

        $ticket = DB::transaction(function () use ($data, $request) {
            $ticket = Ticket::create(array_merge(
                Arr::except($data, ['attachments']),
                ['created_by' => $request->user()->id]
            ));
            $ticket->setSlaDeadlines();
            $ticket->save();

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $file->store('ticket-attachments', 'local');
                    $ticket->attachments()->create([
                        'user_id'       => $request->user()->id,
                        'filename'      => basename($path),
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type'     => $file->getMimeType(),
                        'size'          => $file->getSize(),
                        'path'          => $path,
                    ]);
                }
            }

            TicketHistory::create([
                'ticket_id'  => $ticket->id,
                'user_id'    => $request->user()->id,
                'action'     => 'created',
                'created_at' => now(),
            ]);

            return $ticket;
        });

        // Notify only the assigned IT staff member
        $ticket->assignee?->notify(new TicketCreated($ticket));

        // Confirmation to the requester with their ticket number
        $request->user()->notify(new TicketReceived($ticket));

        return response()->json($ticket->load(['creator', 'department', 'attachments']), 201);
    }

    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('view', $ticket);

        $relations = [
            'creator',
            'assignee',
            'department',
            'comments' => function ($query) use ($request) {
                if (!$request->user()->isItStaff()) {
                    $query->where('is_internal', false);
                }

                $query->with(['user', 'attachments']);
            },
            'attachments',
        ];

        $ticket->load($relations);
        $this->loadHistory($ticket, $request->user());

        return response()->json($ticket);
    }

    private function loadHistory(Ticket $ticket, User $viewer): void
    {
        $history = $ticket->histories()->with('user')->orderBy('created_at')->orderBy('id');
        if (!$viewer->isItStaff()) {
            // Internal notes must not show up in the requester's timeline.
            $history->where(fn ($q) => $q->whereNull('field')->orWhere('field', '!=', 'internal'));
        }

        $entries = $history->get();
        if ($viewer->isItStaff()) {
            $entries->where('field', 'assigned_to')->makeVisible(TicketHistory::ASSIGNMENT_DETAILS);
        }
        $ticket->setRelation('histories', $entries);
    }

    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('update', $ticket);

        $data = $request->validate([
            'version'     => 'required|integer',
            'title'       => 'sometimes|string|max:255',
            'description' => 'sometimes|string|max:10000',
            'priority'    => 'sometimes|in:low,medium,high,critical',
            'category'    => 'nullable|string|max:100',
            'subcategory' => 'nullable|string|max:100',
        ]);

        $expectedVersion = $data['version'];
        unset($data['version']);

        $ticket->optimisticUpdate($data, $expectedVersion);
        return response()->json($ticket->load(['creator', 'assignee', 'department']));
    }

    public function updateStatus(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('updateStatus', $ticket);

        $data = $request->validate(['status' => 'required|in:open,in_progress,pending,resolved,closed']);

        $oldStatus = $ticket->status;
        $ticket->status = $data['status'];

        if ($data['status'] === 'resolved' && !$ticket->resolved_at) {
            $ticket->resolved_at = now();
        }
        if ($data['status'] === 'closed' && !$ticket->closed_at) {
            $ticket->closed_at = now();
        }
        $ticket->save();

        TicketHistory::create([
            'ticket_id'  => $ticket->id,
            'user_id'    => $request->user()->id,
            'action'     => 'status_changed',
            'field'      => 'status',
            'old_value'  => $oldStatus,
            'new_value'  => $data['status'],
            'created_at' => now(),
        ]);

        $ticket->creator->notify(new TicketStatusChanged($ticket, $oldStatus));

        return response()->json($ticket);
    }

    public function assign(Request $request, Ticket $ticket): JsonResponse
    {
        $this->authorize('assign', $ticket);

        $data = $request->validate([
            'assigned_to' => ['bail', 'present', 'nullable', 'integer', new TicketAssignee],
            'expected_assigned_to' => 'sometimes|nullable|integer',
            'reason' => 'nullable|string|max:500',
        ]);

        $target = $data['assigned_to'] === null ? null : (int) $data['assigned_to'];
        $ticket = DB::transaction(function () use ($ticket, $data, $target, $request) {
            // Re-read under lock so concurrent transfers cannot record the same previous owner.
            $current = Ticket::lockForUpdate()->findOrFail($ticket->id);
            if (array_key_exists('expected_assigned_to', $data)) {
                $expected = $data['expected_assigned_to'] === null ? null : (int) $data['expected_assigned_to'];
                abort_if($current->assigned_to !== $expected, 409, 'The assignee has changed. Refresh the ticket.');
            }
            if ($current->assigned_to === $target) {
                return $current->load('assignee');
            }

            $previousId = $current->assigned_to;
            $previousName = $current->assignee?->name;
            $current->assigned_to = $target;
            if ($target !== null && !$current->first_response_at) {
                $current->first_response_at = now();
            }
            $current->save();
            $current->load('assignee');
            $current->histories()->create([
                'user_id' => $request->user()->id,
                'action' => 'assignee_changed',
                'field' => 'assigned_to',
                'old_assignee_id' => $previousId,
                'new_assignee_id' => $target,
                'old_value' => $previousName,
                'new_value' => $current->assignee?->name,
                'reason' => $data['reason'] ?? null,
                'created_at' => now(),
            ]);

            return $current;
        });

        if ($ticket->wasChanged('assigned_to') && $ticket->assignee) {
            $ticket->assignee->notify(new TicketAssigned($ticket));
        }

        $this->loadHistory($ticket, $request->user());
        return response()->json($ticket);
    }

    public function destroy(Ticket $ticket): JsonResponse
    {
        $this->authorize('delete', $ticket);
        DatabaseNotification::where('data->ticket_id', $ticket->id)->delete();
        $ticket->delete();
        return response()->json(null, 204);
    }
}
