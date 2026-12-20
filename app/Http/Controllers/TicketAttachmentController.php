<?php

namespace App\Http\Controllers;

use App\Models\TicketAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketAttachmentController extends Controller
{
    public function download(Request $request, TicketAttachment $attachment): StreamedResponse
    {
        $attachment->loadMissing('message.ticket');
        $message = $attachment->message;
        $ticket = $message?->ticket;

        abort_if(! $message || ! $ticket, 404);

        $user = $request->user();
        $canHandle = $user->can('handle-ticket', $ticket);
        $isOwnerPublic = $ticket->user_id === $user->id && ! $message->is_internal;

        abort_unless($canHandle || $isOwnerPublic, 403);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name);
    }
}
