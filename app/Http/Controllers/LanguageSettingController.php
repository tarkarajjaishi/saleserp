<?php
namespace App\Http\Controllers;

use App\Localization\LocalizationStore;
use App\Localization\PackCatalog;
use Illuminate\Http\Request;

class LanguageSettingController extends Controller
{
    public function __construct(private readonly PackCatalog $catalog) {}

    // Laravel may construct controllers before tenancy middleware runs.
    // Resolve the DB-scoped store only when an action executes.
    private function localizationStore(): LocalizationStore
    {
        return app(LocalizationStore::class);
    }

    public function listing()
    {
        $languages = $this->localizationStore()->languages()->map(function ($language) {
            $entries = $this->localizationStore()->table('entries')->where('locale', $language->locale)->where('deprecated', false);
            $language->total = (clone $entries)->count();
            $language->translated = (clone $entries)->whereRaw("TRIM(COALESCE(CASE WHEN customized = 1 THEN custom_value ELSE supplied_value END, '')) <> ''")->count();
            // Preserved legacy overrides may need review. Values rejected by the
            // runtime validator use English fallback and must not inflate coverage.
            foreach ((clone $entries)->where('customized', true)->where('needs_review', true)
                ->whereRaw("TRIM(COALESCE(custom_value, '')) <> ''")->get(['source', 'custom_value']) as $reviewed) {
                try { \App\Localization\TranslationValueValidator::validate($reviewed->source, $reviewed->custom_value); }
                catch (\Illuminate\Validation\ValidationException $error) { $language->translated--; }
            }
            return $language;
        });
        return view('localization.index', ['languages' => $languages, 'defaultLocale' => $this->localizationStore()->defaultLocale()]);
    }

    public function create()
    {
        $installed = $this->localizationStore()->languages()->pluck('locale')->all();
        return view('localization.create', ['available' => array_diff_key($this->catalog->languages(), array_flip($installed))]);
    }

    public function store(Request $request)
    {
        $this->writable();
        $data = $request->validate(['locale' => ['required', 'string', 'max:20', \Illuminate\Validation\Rule::in(array_keys($this->catalog->languages()))]]);
        $this->localizationStore()->addLanguage($data['locale']);
        return redirect()->route('languages')->with('success', __('Language added successfully.'));
    }

    public function index(Request $request, string $language)
    {
        $locale = $this->catalog->canonical($language);
        abort_unless($locale && $this->localizationStore()->installed($locale, false), 404);
        if ($locale !== $language) return redirect()->route('languages.translations.index', ['language' => $locale]);
        $request->validate(['q' => 'nullable|string|max:200']);
        $query = $this->localizationStore()->table('entries')->where('locale', $locale)->where('deprecated', false);
        $search = $request->input('q');
        if ($search !== null && $search !== '') $query->where(fn ($q) => $q->where('key', 'like', '%'.$search.'%')->orWhere('source', 'like', '%'.$search.'%')->orWhere('custom_value', 'like', '%'.$search.'%')->orWhere('supplied_value', 'like', '%'.$search.'%'));
        $view = view($request->ajax() ? 'localization.entries' : 'localization.editor', [
            'language' => $this->localizationStore()->languages()->firstWhere('locale', $locale),
            'entries' => $query->orderBy('group')->orderBy('id')->paginate(25)->appends($request->only('q')),
        ]);
        return $request->ajax() ? response($view)->header('X-Localization-Partial', '1') : $view;
    }

    public function update(Request $request)
    {
        $this->writable();
        $data = $request->validate(['id' => 'required|integer|min:1', 'version' => 'required|integer|min:1', 'value' => 'nullable|string|max:10000', 'reset' => 'nullable|boolean', 'q' => 'nullable|string|max:200', 'page' => 'nullable|integer|min:1']);
        $this->localizationStore()->edit($data['id'], $data['version'], $data['value'] ?? null, $request->boolean('reset'));
        $entry = $this->localizationStore()->table('entries')->where('id', $data['id'])->first();
        if ($request->expectsJson()) return response()->json(['success' => true, 'version' => $entry->version, 'value' => $entry->customized ? $entry->custom_value : $entry->supplied_value, 'customized' => (bool) $entry->customized, 'needs_review' => (bool) $entry->needs_review]);
        return redirect()->route('languages.translations.index', ['language' => $entry->locale, 'q' => $data['q'] ?? null, 'page' => $data['page'] ?? 1])->with('success', __('Translation saved.'));
    }

    public function setDefault(Request $request)
    {
        $this->writable();
        $data = $request->validate(['locale' => 'required|string|max:20']);
        $this->localizationStore()->setDefault($data['locale']);
        return back()->with('success', __('Default language updated.'));
    }

    public function languageDelete(Request $request)
    {
        $this->writable();
        $data = $request->validate(['locale' => 'required|string|max:20', 'enabled' => 'required|boolean']);
        $this->localizationStore()->enable($data['locale'], $request->boolean('enabled'));
        return back()->with('success', __('Language status updated.'));
    }

    public function languageSwitch(Request $request, string $lang)
    {
        $locale = $this->catalog->canonical($lang);
        abort_unless($locale && $this->localizationStore()->installed($locale), 422, 'Select an active installed language.');
        $this->localizationStore()->saveUserLocale(auth()->id(), $locale);
        $request->session()->put('localization.'.$this->localizationStore()->context->identity(), $locale);
        return back();
    }

    private function writable(): void
    {
        abort_unless(config('app.user_verified', false), 403, 'This feature is disabled for demo.');
    }
}
