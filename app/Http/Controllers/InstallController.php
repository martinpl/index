<?php

namespace App\Http\Controllers;

use App\Actions\EnsureAppKey;
use App\Actions\InstallSite;
use App\Concerns\ProfileValidationRules;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rules\Password;

class InstallController extends Controller
{
    use ProfileValidationRules;

    /**
     * Show the installer, or install the main site on the requested domain when its form is submitted.
     */
    public function __invoke(Request $request, InstallSite $installSite, EnsureAppKey $ensureAppKey): Response|RedirectResponse
    {
        if (! $request->isMethod('POST')) {
            return $this->form(new MessageBag);
        }

        // There is no session to hold a CSRF token yet.
        $origin = $request->header('Origin');
        if ($origin !== null && parse_url($origin, PHP_URL_HOST) !== $request->getHost()) {
            return response(status: 403);
        }

        if (! $ensureAppKey->isPossible()) {
            return $this->form(new MessageBag(['environment' => __('The .env file is not writable.')]));
        }

        Artisan::call('migrate', ['--force' => true]);

        $validator = Validator::make($request->all(), [
            'site_name' => ['required', 'string', 'max:255'],
            ...$this->profileRules(),
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        if ($validator->fails()) {
            return $this->form($validator->errors());
        }

        $data = $validator->validated();

        DB::transaction(fn () => $installSite(Site::create(['domain' => $request->getHost()]), $data['site_name'], [
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]));

        // Goes last, as `artisan serve` restarts when the environment file changes.
        $ensureAppKey();

        return redirect(url('dashboard'));
    }

    protected function form(MessageBag $errors): Response
    {
        return response()->view('install', ['errors' => $errors], $errors->isEmpty() ? 200 : 422);
    }
}
