<?php

namespace UgAddress;

/**
 * UgAddress — Cascading Uganda address selector SDK for PHP.
 *
 * District → County/Division → Sub-county → Parish → Village
 *
 * Usage:
 *   require_once 'vendor/autoload.php';
 *   use UgAddress\UgAddress;
 *
 *   $addr = new UgAddress();
 *   print_r($addr->getDistricts());
 *
 *   $addr->selectDistrict('32');       // Kampala
 *   $addr->selectCounty('69');         // Kampala Central Division
 *   echo $addr->getFormattedAddress();
 */
class UgAddress
{
    private array $districts;
    private array $counties;
    private array $subcounties;
    private array $parishes;
    private array $villages;

    private array $state = [
        'districtId'   => null,
        'countyId'     => null,
        'subcountyId'  => null,
        'parishId'     => null,
        'villageId'    => null,
    ];

    /** @var array<string, callable[]> */
    private array $listeners = [
        'districtChange'  => [],
        'countyChange'    => [],
        'subcountyChange' => [],
        'parishChange'    => [],
        'villageChange'   => [],
    ];

    public function __construct()
    {
        $data = Data::load();
        $this->districts   = $data['districts'];
        $this->counties    = $data['counties'];
        $this->subcounties = $data['subcounties'];
        $this->parishes    = $data['parishes'];
        $this->villages    = $data['villages'];
    }

    // ── Data getters ──────────────────────────────────────────────────────────

    /** Return all districts sorted alphabetically. */
    public function getDistricts(): array
    {
        return $this->sortByName($this->districts);
    }

    /** Return counties/divisions for the given or currently selected district. */
    public function getCounties(?string $districtId = null): array
    {
        $id = $districtId ?? $this->state['districtId'];
        if ($id === null) return [];
        return $this->sortByName(array_values(
            array_filter($this->counties, fn($c) => $c['district'] === (string)$id)
        ));
    }

    /** Return sub-counties for the given or currently selected county. */
    public function getSubcounties(?string $countyId = null): array
    {
        $id = $countyId ?? $this->state['countyId'];
        if ($id === null) return [];
        return $this->sortByName(array_values(
            array_filter($this->subcounties, fn($s) => $s['county'] === (string)$id)
        ));
    }

    /** Return parishes for the given or currently selected sub-county. */
    public function getParishes(?string $subcountyId = null): array
    {
        $id = $subcountyId ?? $this->state['subcountyId'];
        if ($id === null) return [];
        return $this->sortByName(array_values(
            array_filter($this->parishes, fn($p) => $p['subcounty'] === (string)$id)
        ));
    }

    /** Return villages for the given or currently selected parish. */
    public function getVillages(?string $parishId = null): array
    {
        $id = $parishId ?? $this->state['parishId'];
        if ($id === null) return [];
        return $this->sortByName(array_values(
            array_filter($this->villages, fn($v) => $v['parish'] === (string)$id)
        ));
    }

    // ── Selection methods ─────────────────────────────────────────────────────

    /** Select a district and reset all downstream selections. */
    public function selectDistrict(string $districtId): static
    {
        $this->state = [
            'districtId'  => $districtId,
            'countyId'    => null,
            'subcountyId' => null,
            'parishId'    => null,
            'villageId'   => null,
        ];
        $this->emit('districtChange', [
            'districtId' => $districtId,
            'counties'   => $this->getCounties(),
        ]);
        return $this;
    }

    /** Select a county and reset all downstream selections. */
    public function selectCounty(string $countyId): static
    {
        $this->state['countyId']    = $countyId;
        $this->state['subcountyId'] = null;
        $this->state['parishId']    = null;
        $this->state['villageId']   = null;
        $this->emit('countyChange', [
            'countyId'    => $countyId,
            'subcounties' => $this->getSubcounties(),
        ]);
        return $this;
    }

    /** Select a sub-county and reset all downstream selections. */
    public function selectSubcounty(string $subcountyId): static
    {
        $this->state['subcountyId'] = $subcountyId;
        $this->state['parishId']    = null;
        $this->state['villageId']   = null;
        $this->emit('subcountyChange', [
            'subcountyId' => $subcountyId,
            'parishes'    => $this->getParishes(),
        ]);
        return $this;
    }

    /** Select a parish and reset village selection. */
    public function selectParish(string $parishId): static
    {
        $this->state['parishId']  = $parishId;
        $this->state['villageId'] = null;
        $this->emit('parishChange', [
            'parishId' => $parishId,
            'villages' => $this->getVillages(),
        ]);
        return $this;
    }

    /** Select a village. */
    public function selectVillage(string $villageId): static
    {
        $this->state['villageId'] = $villageId;
        $this->emit('villageChange', ['villageId' => $villageId]);
        return $this;
    }

    // ── Reading the selection ─────────────────────────────────────────────────

    /**
     * Return the full current selection.
     * Each level is either an associative array or null if not selected.
     */
    public function getSelection(): array
    {
        return [
            'district'  => $this->findById($this->districts,   $this->state['districtId']),
            'county'    => $this->findById($this->counties,     $this->state['countyId']),
            'subcounty' => $this->findById($this->subcounties,  $this->state['subcountyId']),
            'parish'    => $this->findById($this->parishes,     $this->state['parishId']),
            'village'   => $this->findById($this->villages,     $this->state['villageId']),
        ];
    }

    /**
     * Return a human-readable formatted address string.
     * Example: "Church Zone, Bukesa, Kampala Central, Kampala Central Division, Kampala"
     */
    public function getFormattedAddress(): string
    {
        $sel   = $this->getSelection();
        $order = ['village', 'parish', 'subcounty', 'county', 'district'];
        $parts = [];
        foreach ($order as $key) {
            if ($sel[$key] !== null) {
                $parts[] = $this->titleCase($sel[$key]['name']);
            }
        }
        return implode(', ', $parts);
    }

    /** Clear all selections. Returns $this for chaining. */
    public function reset(): static
    {
        $this->state = [
            'districtId'  => null,
            'countyId'    => null,
            'subcountyId' => null,
            'parishId'    => null,
            'villageId'   => null,
        ];
        return $this;
    }

    // ── Event listeners ───────────────────────────────────────────────────────

    /** Fires when a district is selected. Callback receives ['districtId', 'counties']. */
    public function onDistrictChange(callable $fn): static
    {
        return $this->on('districtChange', $fn);
    }

    /** Fires when a county is selected. Callback receives ['countyId', 'subcounties']. */
    public function onCountyChange(callable $fn): static
    {
        return $this->on('countyChange', $fn);
    }

    /** Fires when a sub-county is selected. Callback receives ['subcountyId', 'parishes']. */
    public function onSubcountyChange(callable $fn): static
    {
        return $this->on('subcountyChange', $fn);
    }

    /** Fires when a parish is selected. Callback receives ['parishId', 'villages']. */
    public function onParishChange(callable $fn): static
    {
        return $this->on('parishChange', $fn);
    }

    /** Fires when a village is selected. Callback receives ['villageId']. */
    public function onVillageChange(callable $fn): static
    {
        return $this->on('villageChange', $fn);
    }

    // ── Direct lookup helpers ─────────────────────────────────────────────────

    public function findDistrict(string $id): ?array  { return $this->findById($this->districts,   $id); }
    public function findCounty(string $id): ?array    { return $this->findById($this->counties,    $id); }
    public function findSubcounty(string $id): ?array { return $this->findById($this->subcounties, $id); }
    public function findParish(string $id): ?array    { return $this->findById($this->parishes,    $id); }
    public function findVillage(string $id): ?array   { return $this->findById($this->villages,    $id); }

    // ── Internals ─────────────────────────────────────────────────────────────

    private function on(string $event, callable $fn): static
    {
        $this->listeners[$event][] = $fn;
        return $this;
    }

    private function emit(string $event, array $payload): void
    {
        foreach ($this->listeners[$event] ?? [] as $fn) {
            $fn($payload);
        }
    }

    private function findById(array $collection, ?string $id): ?array
    {
        if ($id === null) return null;
        foreach ($collection as $item) {
            if ((string)$item['id'] === (string)$id) return $item;
        }
        return null;
    }

    private function sortByName(array $arr): array
    {
        usort($arr, fn($a, $b) => strcmp($a['name'], $b['name']));
        return $arr;
    }

    private function titleCase(string $str): string
    {
        return mb_convert_case(strtolower($str), MB_CASE_TITLE, 'UTF-8');
    }
}