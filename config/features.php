<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Identidad textual y correos
    |--------------------------------------------------------------------------
    */
    'email_footer_text' => env('FEATURE_EMAIL_FOOTER_TEXT', 'System.Admin'),

    /*
    |--------------------------------------------------------------------------
    | Destinatarios de correo (consumidos por Serebo v1 vía API)
    |--------------------------------------------------------------------------
    | Sin valores por defecto: todo se define en el .env.
    | Las listas son correos separados por coma.
    */
    'emails' => [
        'notifications' => [
            'cre_already_sent' => ['to' => '', 'cc' => env('MAIL_CRE_ALREADY_SENT_CC', '')],
            'cre_as_built' => ['to' => '', 'cc' => env('MAIL_CRE_AS_BUILT_CC', '')],
            'cre_conciliation_shipment' => ['to' => env('MAIL_CRE_CONCILIATION_SHIPMENT_TO', ''), 'cc' => env('MAIL_CRE_CONCILIATION_SHIPMENT_CC', '')],
            'cre_project_return_materials' => ['to' => env('MAIL_CRE_PROJECT_RETURN_MATERIALS_TO', ''), 'cc' => env('MAIL_CRE_PROJECT_RETURN_MATERIALS_CC', '')],
            'status_project_has_been_created' => ['to' => env('MAIL_ESTADO_PROJECT_HAS_BEEN_CREATED_TO', ''), 'cc' => env('MAIL_ESTADO_PROJECT_HAS_BEEN_CREATED_CC', '')],
            'status_approved' => ['to' => env('MAIL_ESTADO_APPROVED_TO', ''), 'cc' => env('MAIL_ESTADO_APPROVED_CC', '')],
            'status_assign_to' => ['to' => env('MAIL_ESTADO_ASSIGN_TO_TO', ''), 'cc' => env('MAIL_ESTADO_ASSIGN_TO_CC', '')],
            'status_in_progress' => ['to' => env('MAIL_ESTADO_IN_PROGRESS_TO', ''), 'cc' => env('MAIL_ESTADO_IN_PROGRESS_CC', '')],
            'status_paused' => ['to' => env('MAIL_ESTADO_PAUSED_TO', ''), 'cc' => env('MAIL_ESTADO_PAUSED_CC', '')],
            'status_completed' => ['to' => env('MAIL_ESTADO_COMPLETED_TO', ''), 'cc' => env('MAIL_ESTADO_COMPLETED_CC', '')],
            'status_project_energized' => ['to' => env('MAIL_ESTADO_PROJECT_ENERGIZED_TO', ''), 'cc' => env('MAIL_ESTADO_PROJECT_ENERGIZED_CC', '')],
            'status_cre_return_order' => ['to' => env('MAIL_ESTADO_CRE_RETURN_ORDER_TO', ''), 'cc' => env('MAIL_ESTADO_CRE_RETURN_ORDER_CC', '')],
            'status_project_return_materials' => ['to' => env('MAIL_ESTADO_PROJECT_RETURN_MATERIALS_TO', ''), 'cc' => env('MAIL_ESTADO_PROJECT_RETURN_MATERIALS_CC', '')],
            'status_conciliation_reception' => ['to' => env('MAIL_ESTADO_CONCILIATION_RECEPTION_TO', ''), 'cc' => env('MAIL_ESTADO_CONCILIATION_RECEPTION_CC', '')],
            'report_external' => ['to' => env('MAIL_REPORTE_EXTERNO_TO', ''), 'cc' => env('MAIL_REPORTE_EXTERNO_CC', '')],
            'report_internal' => ['to' => env('MAIL_REPORTE_INTERNO_TO', ''), 'cc' => env('MAIL_REPORTE_INTERNO_CC', '')],
            'report_daily' => ['to' => env('MAIL_REPORTE_DIARIO_TO', ''), 'cc' => env('MAIL_REPORTE_DIARIO_CC', '')],
            'net_building' => ['to' => env('MAIL_REPORTE_REDES_TO', ''), 'cc' => ''],
            'clarification' => ['to' => env('MAIL_ACLARACION_TO', ''), 'cc' => ''],
            'test_mail' => ['to' => env('MAIL_PRUEBA_TO', ''), 'cc' => ''],
        ],

        // Fiscales CRE y sus supervisores. Admite hasta 30 grupos sin tocar código.
        'cre_groups' => array_map(fn (int $i) => [
            'fiscals'     => env("MAIL_CRE_GRUPO_{$i}_FISCALES", ''),
            'supervisors' => env("MAIL_CRE_GRUPO_{$i}_SUPERVISORES", ''),
        ], range(1, 30)),

        // Reglas especiales: en los ESTADOS indicados se agrega COPIA; en los demás se quita.
        'cre_rules' => array_map(fn (int $i) => [
            'if_fiscal' => env("MAIL_CRE_REGLA_{$i}_SI_FISCAL", ''),
            'if_in_cc'  => env("MAIL_CRE_REGLA_{$i}_SI_EN_COPIA", ''),
            'statuses'  => env("MAIL_CRE_REGLA_{$i}_ESTADOS", ''),
            'cc'        => env("MAIL_CRE_REGLA_{$i}_COPIA", ''),
        ], range(1, 10)),

        // Fiscales internos retirados y quién los reemplaza.
        'replacements' => array_map(fn (int $i) => [
            'from'  => env("MAIL_REEMPLAZO_{$i}_ORIGEN", ''),
            'email' => env("MAIL_REEMPLAZO_{$i}_CORREO", ''),
            'name'  => env("MAIL_REEMPLAZO_{$i}_NOMBRE", ''),
        ], range(1, 10)),

        'cre_budget_viewers' => env('MAIL_CRE_VER_PRESUPUESTO', ''),
        'system_v2_access'   => env('MAIL_ACCESO_SISTEMA_V2', ''),

        'names' => [
            'project_return_materials' => env('MAIL_NOMBRE_PROJECT_RETURN_MATERIALS', ''),
            'conciliation_shipment' => env('MAIL_NOMBRE_CONCILIATION_SHIPMENT', ''),
            'paused_greeting' => env('MAIL_NOMBRE_PAUSED_GREETING', ''),
            'collection_greeting' => env('MAIL_NOMBRE_COLLECTION_GREETING', ''),
            'unassigned_gis' => env('MAIL_NOMBRE_UNASSIGNED_GIS', ''),
            'unassigned_gir' => env('MAIL_NOMBRE_UNASSIGNED_GIR', ''),
            'dependency_gis' => env('MAIL_NOMBRE_DEPENDENCY_GIS', ''),
            'dependency_gir' => env('MAIL_NOMBRE_DEPENDENCY_GIR', ''),
            'returned_materials_external' => env('MAIL_NOMBRE_RETURNED_MATERIALS_EXTERNAL', ''),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature Flags del Sistema
    |--------------------------------------------------------------------------
    */
    'detailed_tree_trimming' => (bool) env('FEATURE_DETAILED_TREE_TRIMMING', false),
    'enable_general_inventory_report' => (bool) env('FEATURE_ENABLE_GENERAL_INVENTORY_REPORT', false),
    'enable_movement_material_tracking_report' => (bool) env('FEATURE_ENABLE_MOVEMENT_MATERIAL_TRACKING_REPORT', false),

    /*
    |--------------------------------------------------------------------------
    | Reglas de Administración de Estados
    |--------------------------------------------------------------------------
    */
    'manual_reconciliation_approval' => (bool) env('FEATURE_MANUAL_RECONCILIATION_APPROVAL', false),
    'deny_as_built_pending_cre'      => (bool) env('FEATURE_DENY_AS_BUILT_PENDING_CRE', false),
];