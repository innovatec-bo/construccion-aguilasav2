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