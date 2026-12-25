<?php

/*
 * Klasse jeder Tabelle (übernommen aus myChurchPortal ADR-0012):
 *   config   – Einstellungen und Definitionen, überleben ein Zurücksetzen
 *   identity – Konten und Anmeldung, überleben ein Zurücksetzen
 *   system   – Schema-Stand, Jobs, Protokoll
 *   data     – Fachdaten und ihre Import-Spuren: werden bei reset_on_deploy geleert und neu migriert
 *
 * Ein Test schlägt fehl, sobald eine Tabelle in der Datenbank keine Klasse hat.
 */

return [
    // Laravel
    'migrations' => 'system',
    'cache' => 'system',
    'cache_locks' => 'system',
    'jobs' => 'system',
    'job_batches' => 'system',
    'failed_jobs' => 'system',
    'users' => 'identity',
    'password_reset_tokens' => 'identity',
    'sessions' => 'identity',

    // Kern
    'core_settings' => 'config',
    'core_roles' => 'config',
    'core_role_permissions' => 'config',
    'core_group_roles' => 'config',
    'core_level_grants' => 'config',
    'core_level_rules' => 'config',
    'core_user_roles' => 'identity',
    'core_user_links_kept' => 'identity',
    'core_two_factor' => 'identity',
    'core_synology_users' => 'identity',
    'core_avatars' => 'identity',
    'core_views' => 'config',
    'core_fields' => 'config',
    'core_field_values' => 'data',
    'core_import_profiles' => 'config',
    'core_import_changes' => 'data',
    'core_audit_log' => 'system',
    'core_external_ids' => 'data',
    'core_import_runs' => 'data',

    // Personen
    'people_households' => 'data',
    'people_persons' => 'data',
    'people_addresses' => 'data',
    'people_contacts' => 'data',
    'people_relationships' => 'data',

    // Termine, Reservationen, Dienstplan (aus kOOL migriert → Fachdaten)
    'events_groups' => 'data',
    'events_events' => 'data',
    'reservations_reservations' => 'data',
    'reservations_groups' => 'config',   // Raumverwaltung: überlebt das Leeren, die kOOL-Migration ergänzt und aktualisiert nur
    'reservations_resources' => 'config',
    'reservations_rooms' => 'config',   // einzelne Räume, auch nicht buchbare
    'reservations_resource_rooms' => 'config',
    'reservations_resource_owners' => 'config',   // von Hand gepflegt, überlebt die kOOL-Migration
    'reservations_resource_muted' => 'config',
    'reservations_resource_files' => 'config',
    'access_groups' => 'config',   // Schliessgruppen und Berechtigungen überleben die kOOL-Migration (App\Modules\Access\AccessGroups)
    'access_group_grants' => 'config',
    // Schlüsselverwaltung: überlebt die kOOL-Migration, die nur ergänzt (App\Modules\Keys\Keys)
    'keys_keys' => 'config',
    'keys_aliases' => 'config',
    'keys_assignments' => 'config',
    'rota_duties' => 'data',
    'people_groups' => 'data',
    'people_group_grants' => 'data',
    'people_role_rights_kept' => 'config',
    'people_member_requests' => 'data',
    'people_group_change_requests' => 'data',
    'people_contact_requests' => 'data',
    'people_change_requests' => 'data',
    'people_group_members' => 'data',
    'people_small_groups' => 'data',
    'people_small_group_members' => 'data',
    'rota_duty_groups' => 'data',
    'rota_duty_people' => 'data',
    'rota_duty_event_groups' => 'data',
    'rota_event_duties' => 'data',
    'rota_consensus' => 'data',
    'rota_ical_tokens' => 'config',
    'rota_consensus_comments' => 'data',
    'rota_slots' => 'data',
    'rota_preferences' => 'data',
    'rota_drafts' => 'data',
    'rota_draft_slots' => 'data',
    'rota_swaps' => 'data',
    'rota_swap_people' => 'data',

    // Infoseiten (News, aus kOOL migriert) und Registrierungen
    'portal_news' => 'data',
    'portal_pages' => 'config',
    'portal_links' => 'config',
    'core_registrations' => 'identity',

    // Terminfinder: Umfragen und Abwesenheiten der Benutzer
    'finder_polls' => 'data',
    'finder_options' => 'data',
    'finder_votes' => 'data',
    'finder_absences' => 'data',

    // Chat: Kanäle sind Einstellungen, Beiträge Fachdaten
    'chat_channels' => 'config',
    'chat_categories' => 'config',
    'chat_messages' => 'data',
    'chat_votes' => 'data',
    'chat_mentions' => 'data',
    'chat_ticket_counters' => 'data',
    'chat_private_threads' => 'data',
    'chat_private_members' => 'data',
    'chat_private_messages' => 'data',

    // Plugins: Installation und Freigaben sind Einstellungen, gemeldete Aufgaben Systemzustand
    'core_plugins' => 'config',
    'core_plugin_todos' => 'system',

    // Geplante Aufgaben: letzter Lauf und letzter Anstoss
    'core_scheduled_tasks' => 'system',
    'core_schedule_triggers' => 'system',
];
