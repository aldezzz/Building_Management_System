<?php

namespace App\Support;

class BmsPermissions
{
    public const ALL = [
        'overview'      => 'Overview & 3D Floorplan',
        'cleanroom'     => 'Temp & RH Monitoring',
        'water_view'    => 'Water Usage (View Dashboard)',
        'water_input'   => 'Water Usage (Input / Foto Meteran)',
        'trends'        => 'Trends & Historian',
        'datalog'       => 'Data & Alarm Log',
        'ack_alarm'     => 'Acknowledge / Tindak Lanjut Alarm',
        'ai_summary'    => 'AI Plant Briefing (Gemini)',
        'reports'       => 'Reports & Export (CSV / PDF)',
        'ahu_control'   => 'Edit / Control Setpoint AHU',
        'manage_users'  => 'User & Access Management',
        'tv_mode'       => 'TV Display Mode',
    ];

    public const ROLE_PRESETS = [
        'it_eng' => [
            'label' => 'IT-Eng',
            'perms' => [
                'overview', 'cleanroom', 'water_view', 'water_input',
                'trends', 'datalog', 'ack_alarm', 'ai_summary',
                'reports', 'ahu_control', 'manage_users', 'tv_mode',
            ],
        ],
        'manager' => [
            'label' => 'Manager',
            'perms' => ['overview', 'cleanroom', 'water_view', 'trends', 'datalog', 'ai_summary', 'reports', 'tv_mode'],
        ],
        'assistant_manager' => [
            'label' => 'Assistant Manager',
            'perms' => ['overview', 'cleanroom', 'water_view', 'trends', 'datalog', 'ack_alarm', 'ai_summary', 'reports', 'tv_mode'],
        ],
        'section_head' => [
            'label' => 'Section Head',
            'perms' => ['overview', 'cleanroom', 'water_view', 'water_input', 'trends', 'datalog', 'ack_alarm', 'ai_summary', 'reports', 'tv_mode'],
        ],
        'qa' => [
            'label' => 'QA',
            'perms' => ['overview', 'cleanroom', 'water_view', 'trends', 'datalog', 'reports', 'tv_mode'],
        ],
        'teknisi' => [
            'label' => 'Teknisi',
            'perms' => ['water_input'],
        ],
        'tv_mode' => [
            'label' => 'TV Mode',
            'perms' => ['overview', 'tv_mode'],
        ],
    ];

    public static function normalizeRole(?string $role): string
    {
        $r = strtolower(trim((string) $role));
        return match ($r) {
            'admin', 'it-eng', 'it_eng', 'iteng' => 'it_eng',
            'director', 'manager' => 'manager',
            'ass_mgr', 'assmgr', 'assistant_manager', 'assistant manager' => 'assistant_manager',
            'sec_head', 'sechead', 'section_head', 'section head', 'engineer' => 'section_head',
            'qa' => 'qa',
            'teknisi', 'technician', 'operator' => 'teknisi',
            'tv', 'tv_mode', 'kiosk' => 'tv_mode',
            default => 'qa',
        };
    }

    public static function roleLabel(?string $role): string
    {
        $norm = self::normalizeRole($role);
        return self::ROLE_PRESETS[$norm]['label'] ?? ucfirst($norm);
    }

    public static function resolve(?string $role, ?string $rawJson): array
    {
        $norm = self::normalizeRole($role);
        if ($norm === 'it_eng') {
            return array_keys(self::ALL);
        }
        if ($rawJson) {
            $decoded = json_decode($rawJson, true);
            if (is_array($decoded)) {
                $valid = array_values(array_intersect($decoded, array_keys(self::ALL)));
                return $valid;
            }
        }
        return self::ROLE_PRESETS[$norm]['perms'] ?? ['overview'];
    }
}
