<?php

namespace App\Http\Controllers;

use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Models\ContactMessage;
use App\Notifications\ContactReceived;
use App\Support\AdminAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContactController extends Controller
{
    public const TOPICS = ['Pertanyaan umum', 'Kendala akun', 'Kerja sama perusahaan', 'Pembayaran lowongan', 'Hapus data saya'];

    public function show(): View
    {
        return view('contact', ['topics' => self::TOPICS]);
    }

    public function store(Request $request): RedirectResponse
    {
        // The route needs an account ('auth'): the sender is always the signed-in user, never typed in.
        $user = $request->user();

        $data = $request->validate([
            'topic' => ['required', Rule::in(self::TOPICS)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{6,30}$/'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'kb_trap' => ['prohibited'],
        ], ['kb_trap.prohibited' => 'Pesan tidak bisa dikirim.', 'phone.regex' => 'Nomor telepon hanya berisi angka, spasi, +, -, atau tanda kurung.'], ['topic' => 'topik', 'phone' => 'telepon', 'message' => 'pesan']);

        $message = ContactMessage::create([
            'user_id' => $user->id,
            'name' => $user->isCompany() ? ($user->currentCompany()?->name ?? $user->name) : $user->name,
            'email' => $user->email,
            'phone' => $data['phone'] ?? null,
            'topic' => $data['topic'],
            'message' => $data['message'],
        ]);
        Notification::route('mail', config('kabelota.ops_email'))->notify(new ContactReceived($message));
        AdminAlerts::send('contact_message', "Pesan kontak: {$message->topic}", $message->name.': '.Str::limit($message->message, 80), ContactMessageResource::getUrl('index'));

        return redirect()->route('contact')->with('contact_sent', true);
    }
}
