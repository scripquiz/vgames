<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Contracts\View\View;

/** Static pages (PLAN.md §7 step 21). Rules text is editable in Admin → Site settings. */
class PageController extends Controller
{
    public function rules(): View
    {
        $text = trim((string) Setting::get('rules', ''));

        return view('pages.rules', [
            // Blank lines separate paragraphs; the text is escaped in the view.
            'paragraphs' => $text === '' ? [] : preg_split('/\R{2,}/', $text),
        ]);
    }
}
