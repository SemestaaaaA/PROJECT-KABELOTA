<?php

namespace App\Http\Controllers;

use App\Models\Testimonial;
use App\Support\Testimonials;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Testimoni: the public carousel (guests included) and the signed-in form to write one's own. */
class TestimonialController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('testimonials', [
            'testimonials' => Testimonial::published()->limit(12)->get(),
            'canWrite' => Testimonials::canSubmit($user),
            'mine' => $user && Testimonials::canSubmit($user) ? Testimonials::mine($user) : null,
        ]);
    }

    public function write(Request $request): View
    {
        abort_unless(Testimonials::canSubmit($request->user()), 403);
        $mine = Testimonials::mine($request->user());

        return view('testimonial-form', [
            'mine' => $mine,
            'defaults' => Testimonials::defaultsFor($request->user()),
            'ratings' => Testimonial::ratingOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Testimonials::canSubmit($request->user()), 403);

        // A bot that fills the hidden field gets the same thanks and nothing is saved.
        if ($request->filled('kb_trap')) {
            return redirect()->route('testimonials')->with('status', 'Terima kasih. Testimoni Anda menunggu persetujuan admin.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:160'],
            'rating' => ['required', Rule::in(array_keys(Testimonial::ratingOptions()))],
            'quote' => ['required', 'string', 'min:20', 'max:280'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'quote.min' => 'Tulis minimal 20 karakter supaya testimoni bermakna.',
            'quote.max' => 'Testimoni maksimal 280 karakter.',
            'rating.in' => 'Pilih skor 1 sampai 5.',
        ], ['name' => 'nama', 'role' => 'peran', 'rating' => 'skor', 'quote' => 'testimoni', 'photo' => 'foto']);

        Testimonials::submit($request->user(), $data, $request->file('photo'));

        return redirect()->route('testimonials')->with('status', 'Terima kasih. Testimoni Anda menunggu persetujuan admin.');
    }
}
