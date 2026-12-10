<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Settings\SystemSettings;
use Illuminate\Http\JsonResponse;

class SettingsApiController extends Controller
{
    /**
     * Obtener todas las configuraciones consolidadas del sistema.
     */
    public function index(SystemSettings $systemSettings): JsonResponse
    {
        return response()->json([
            'response' => true,
            'message'  => 'Configuraciones recuperadas exitosamente.',
            'data'     => [
                'system'            => $this->formatSystemSettings($systemSettings),
                'status_management' => $this->formatStatusSettings(),
                'emails'            => $this->formatEmailSettings(),
            ],
        ], 200);
    }

    /**
     * Obtener únicamente las configuraciones visuales e identidad del sistema.
     */
    public function system(SystemSettings $systemSettings): JsonResponse
    {
        return response()->json([
            'response' => true,
            'message'  => 'Configuración de identidad visual del sistema recuperada.',
            'data'     => $this->formatSystemSettings($systemSettings),
        ], 200);
    }

    /**
     * Obtener únicamente las reglas de administración de estados.
     */
    public function statusManagement(): JsonResponse
    {
        return response()->json([
            'response' => true,
            'message'  => 'Configuración de administración de estados recuperada.',
            'data'     => $this->formatStatusSettings(),
        ], 200);
    }

    /**
     * Formateador auxiliar para SystemSettings (imágenes desde BD) + flags desde config/features.php.
     */
    private function formatSystemSettings(SystemSettings $settings): array
    {
        return [
            // Gestionados desde la interfaz gráfica (BD)
            'app_logo_url'                  => $settings->getAppLogoUrl(),
            'document_logo_url'             => $settings->getDocumentLogoUrl(),
            'document_logo_real_path'       => $settings->getDocumentLogoRealPath(),
            'pin_marker_url'                => $settings->getPinMarkerUrl(),
            'favicon_url'                   => $settings->getFaviconUrl(),

            // Gestionados desde config/features.php (.env)
            'email_footer_text'             => (string) config('features.email_footer_text', 'System.Admin'),
            'enable_detailed_tree_trimming' => (bool) config('features.detailed_tree_trimming', false),
            'enable_general_inventory_report' => (bool) config('features.enable_general_inventory_report', false),
            'enable_movement_material_tracking_report' => (bool) config('features.enable_movement_material_tracking_report', false),
        ];
    }

    /**
     * Formateador auxiliar para las reglas de administración de estados desde config/features.php.
     */
    private function formatStatusSettings(): array
    {
        return [
            'enable_manual_approvement_for_conciliations' => (bool) config('features.manual_reconciliation_approval', false),
            'no_pending_materials_in_cre_for_as_built'   => (bool) config('features.deny_as_built_pending_cre', false),
        ];
    }

    /**
     * Destinatarios de correo desde config/features.php, ya convertidos en listas limpias.
     */
    private function formatEmailSettings(): array
    {
        $emails = (array) config('features.emails', []);

        return [
            'notifications' => array_map(fn (array $n) => [
                'to' => $this->emailList($n['to']),
                'cc' => $this->emailList($n['cc']),
            ], $emails['notifications'] ?? []),

            'cre_groups' => collect($emails['cre_groups'] ?? [])
                ->map(fn (array $g) => [
                    'fiscals'     => $this->emailList($g['fiscals']),
                    'supervisors' => $this->emailList($g['supervisors']),
                ])
                ->filter(fn (array $g) => $g['fiscals'] !== [])
                ->values()->all(),

            'cre_rules' => collect($emails['cre_rules'] ?? [])
                ->map(fn (array $r) => [
                    'if_fiscal' => $this->emailList($r['if_fiscal']),
                    'if_in_cc'  => $this->emailList($r['if_in_cc']),
                    'statuses'  => $this->csv($r['statuses']),
                    'cc'        => $this->emailList($r['cc']),
                ])
                ->filter(fn (array $r) => $r['cc'] !== [])
                ->values()->all(),

            'replacements' => collect($emails['replacements'] ?? [])
                ->map(fn (array $r) => [
                    'from'  => $this->emailList($r['from'])[0] ?? null,
                    'email' => $this->emailList($r['email'])[0] ?? null,
                    'name'  => trim((string) $r['name']) ?: null,
                ])
                ->filter(fn (array $r) => $r['from'] && $r['email'])
                ->values()->all(),

            'cre_budget_viewers' => $this->emailList($emails['cre_budget_viewers'] ?? ''),
            'system_v2_access'   => $this->emailList($emails['system_v2_access'] ?? ''),
            'names'              => $emails['names'] ?? [],
        ];
    }

    private function csv(?string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $value)))));
    }

    /**
     * Descarta vacíos e inválidos. "fiscal" se conserva: Serebo lo reemplaza por el fiscal del proyecto.
     */
    private function emailList(?string $value): array
    {
        return array_values(array_filter(
            $this->csv($value),
            fn (string $item) => $item === 'fiscal' || filter_var($item, FILTER_VALIDATE_EMAIL)
        ));
    }
}