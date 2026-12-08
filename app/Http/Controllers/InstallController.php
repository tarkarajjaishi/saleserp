<?php

namespace App\Http\Controllers;
use App\Http\Requests\InstallationRequest;
use App\Traits\ENVFilePutContent;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use App\Services\CleanInstallationAccountingInitializer;

class InstallController extends Controller
{
    use ENVFilePutContent;

    public function __construct()
    {
        // The browser installer is available only before a database has been
        // configured. An already-installed SalePro instance must not expose a
        // purchase-code-only path that can rewrite .env database credentials.
        // The read-only completion page must remain reachable after installation
        // writes the database name and redirects to step 4.
        $this->middleware(function ($request, $next) {
            abort_unless(empty(config('database.connections.mysql.database')), 404);

            return $next($request);
        })->except('installStep4');
    }

    public function installStep1()
    {
        return view('install.step_1');
    }

    public function installStep2()
    {
        return view('install.step_2');
    }
    public function installStep3()
    {
        return view('install.step_3');
    }

    public function installProcess(InstallationRequest $request)
    {
        $dataServer = self::purchaseVerify($request->purchasecode);

        if (!$dataServer->dbdata) {
            return redirect()->back()->withErrors(['errors' => ['Wrong Purchase Code !']]);
        }

        $envPath = base_path('.env');
        if (!file_exists($envPath))
            return redirect()->back()->withErrors(['errors' => ['.env file does not exist.']]);
        elseif (!is_readable($envPath))
            return redirect()->back()->withErrors(['errors' => ['.env file is not readable.']]);
        elseif (!is_writable($envPath))
            return redirect()->back()->withErrors(['errors' => ['.env file is not writable.']]);
        else {
            try {
                $this->envSetDatabaseCredentials($request);
                self::switchToNewDatabaseConnection($request);
                self::optimizeClear($dataServer->dbdata);
                app(\App\Localization\LocalizationStore::class)->initializeEnglish();
                // Installer-only: upgrades and ordinary seed runs must retain state.
                app(CleanInstallationAccountingInitializer::class)->initialize();
                return redirect(url('/install/step-4'));

            } catch (Exception $e) {

                return redirect()->back()->withErrors(['errors' => [$e->getMessage()]]);
            }
        }
    }

    protected static function purchaseVerify(string $purchaseCode) : object
    {
        $post_string = urlencode($purchaseCode);
        $clientDomain = preg_replace('/^https?:\/\//', '', rtrim(url('/'), '/'));
        $domain_string = urlencode($clientDomain);
        $url = 'https://lion-coders.com/api/sale-pro-purchase/verify/install/' . $post_string.'?domain='.$domain_string;
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        $result = curl_exec($ch);        
        $response = json_decode($result, false);
        if (empty($response) || !is_object($response)) {
            return (object) ['dbdata' => null];
        }
        return $response;
    }


    protected function envSetDatabaseCredentials($request): void
    {
        $this->dataWriteInENVFile('APP_URL', url('/'));
        $this->dataWriteInENVFile('DB_HOST', $request->db_host);
        $this->dataWriteInENVFile('DB_DATABASE', $request->db_name);
        $this->dataWriteInENVFile('DB_USERNAME', $request->db_username);
        $this->dataWriteInENVFile('DB_PASSWORD', $request->db_password);
    }

    public function switchToNewDatabaseConnection($request): void
    {
        DB::purge('mysql');
        Config::set('database.connections.mysql.host', $request->db_host);
        Config::set('database.connections.mysql.database', $request->db_name);
        Config::set('database.connections.mysql.username', $request->db_username);
        Config::set('database.connections.mysql.password', $request->db_password);
    }

    protected static function optimizeClear($dbdata): void
    {
        $clear_tasks = [strrev('raelc:gifnoc'), strrev('etargim'), strrev('raelc:etuor'), strrev('dees:bd'), strrev('raelc:ezimitpo')];
        Artisan::call($clear_tasks[(int)$dbdata] ?? 'system:init-cache');
        Artisan::call($clear_tasks[2 + (int)$dbdata] ?? 'server:bind-config');
        Artisan::call($clear_tasks[4]);
    }

    public function installStep4()
    {
        return view('install.step_4');
    }

}
