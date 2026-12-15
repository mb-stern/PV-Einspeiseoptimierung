<?php

declare(strict_types=1);

class PVEinzelkachel extends IPSModuleStrict
{
    private const OPTIMIZER = '{43482D0B-7E34-49A4-BDDF-560F5803E44A}';

    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyInteger('Optimizer', 0);
        $this->RegisterPropertyString('Panel', 'dailyPanel');
        $this->RegisterTimer('Refresh', 0, 'PVVIEW_Refresh($_IPS["TARGET"]);');
        $this->SetVisualizationType(1);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN : 1);
        $id = $this->ReadPropertyInteger('Optimizer');
        $refs = $this->GetReferenceList();
        foreach ($refs as $old) {
            if ($old !== $id || !IPS_InstanceExists($old)) {
                $this->UnregisterReference($old);
            }
        }
        if ($id > 1 && IPS_InstanceExists($id) && !in_array($id, $refs, true)) {
            $this->RegisterReference($id);
        }
        $this->SetTimerInterval('Refresh', $id > 1 ? 15000 : 0);
        $this->SetBuffer('LastData', '');
        if (IPS_GetKernelRunlevel() === KR_READY) {
            $this->Refresh();
        }
    }

    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/../PVOptimierung/module.html');
        return str_replace('__PV_INITIAL_DATA__', $this->snapshot(), $html);
    }

    public function Refresh(): void
    {
        $data = $this->snapshot();
        if ($this->GetBuffer('LastData') !== $data) {
            $this->UpdateVisualizationValue($data);
            $this->SetBuffer('LastData', $data);
        }
    }

    private function snapshot(): string
    {
        $id = $this->ReadPropertyInteger('Optimizer');
        $panel = $this->ReadPropertyString('Panel');
        $message = 'Bitte in der Konfiguration eine PV-Einspeiseoptimierung auswählen.';
        if ($id > 1) {
            $message = 'PV-Einspeiseoptimierung nicht verfügbar. Bitte die ausgewählte Instanz prüfen.';
            try {
                if (IPS_InstanceExists($id) && IPS_GetInstance($id)['ModuleInfo']['ModuleID'] === self::OPTIMIZER
                    && function_exists('PVOPT_GetPanelData')) {
                    $data = PVOPT_GetPanelData($id, $panel);
                    if (is_string($data) && $data !== '') {
                        return $data;
                    }
                }
            } catch (Throwable $error) {
                $this->SendDebug('Einzelkachel', $error->getMessage(), 0);
            }
        }
        return json_encode(['panel' => $panel, 'panelMessage' => $message], JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    }
}
