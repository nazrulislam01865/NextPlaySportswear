<?php

namespace App\Services\Catalog;

use App\Support\MarketContext;
use App\Support\PriceTableUnitPrice;
use Illuminate\Validation\ValidationException;

/** Canonical, bounded price matrix. An unfinished matrix can be saved, but never sold. */
final class MarketPriceBookValidator
{
    private string $path;
    private bool $complete = true;

    public function __construct(private string $currency)
    {
        $this->path = 'market_books.'.$currency;
    }

    public function normalize(array $book): array
    {
        $general = $this->table($book['general'] ?? [], 'general');
        $fabrics = $sizes = [];
        foreach ($this->entries($book['fabrics'] ?? [], 'fabrics', 150) as $n => $raw) {
            if (!is_array($raw)) $this->invalid('fabrics', 'Invalid fabric table.');
            $key = (string) ($raw['key'] ?? $raw['fabric_key'] ?? '');
            if (!preg_match('/^(master:[1-9][0-9]*|code:[a-zA-Z0-9_-]{1,120})$/D', $key) || isset($fabrics[$key])) {
                $this->invalid('fabrics', 'Each fabric needs its own unique, valid identity.');
            }
            $fabrics[$key] = $this->table($raw, "fabrics.$n") + [
                'key' => $key, 'fabric_id' => str_starts_with($key,'master:') ? (int) substr($key,7) : null,
                'fabric_code' => $this->text($raw['fabric_code'] ?? '', 120, 'fabrics'),
                'label' => $this->text($raw['label'] ?? $raw['fabric_label'] ?? $key, 180, 'fabrics'),
            ];
        }
        $mainScope = $this->scope($book['main_price_scope'] ?? null);
        foreach ($this->entries($book['size_price_tables'] ?? [], 'size_price_tables', 100) as $n => $raw) {
            if (!is_array($raw) || !($scope = $this->scope($raw)) || isset($sizes[$scope['key']]) || $scope['key'] === ($mainScope['key'] ?? null)) {
                $this->invalid('size_price_tables','Each size table needs a distinct valid scope.');
            }
            $sizes[$scope['key']] = $scope + $this->table($raw,"size_price_tables.$n");
        }

        $adjustments = [];
        foreach ($this->entries($book['adjustments'] ?? [], 'adjustments', 1500) as $key => $raw) {
            if (!is_string($key) || strlen($key) > 350) $this->invalid('adjustments','Invalid adjustment key.');
            // Clearing an independently authored extra is not the same as declaring it free.
            $adjustments[$key] = ($raw === null || $raw === '') ? null : $this->money($raw, 'adjustments');
        }
        if (!array_key_exists('sample',$adjustments) && isset($book['sample_charge']) && $book['sample_charge'] !== '') {
            $adjustments['sample'] = $this->money($book['sample_charge'], 'sample_charge');
        }
        $discount = isset($book['compare_at_price']) && $book['compare_at_price'] !== ''
            ? $this->money($book['compare_at_price'],'compare_at_price') : null;
        $visiblePrice=PriceTableUnitPrice::startingPrice($general);
        if ($discount!==null && (float)$discount>0 && $visiblePrice!==null && $visiblePrice>0 && (float)$discount >= $visiblePrice) {
            $this->invalid('compare_at_price','The discount unit price must be lower than the current storefront “From” price of '.MarketContext::format($visiblePrice,$this->currency).'.');
        }
        return [
            'general' => $general, 'size_price_tables' => array_values($sizes), 'main_price_scope' => $mainScope,
            'fabrics' => array_values($fabrics), 'adjustments' => $adjustments, 'compare_at_price' => $discount,
        ];
    }

    public function complete(): bool { return $this->complete; }

    private function scope(mixed $scope): ?array
    {
        if ($scope === null || $scope === '' || $scope === []) return null;
        if (!is_array($scope) || !preg_match('/^[a-z0-9_-]+:[a-z0-9:_-]+$/iD', (string) ($scope['key'] ?? ''))) {
            $this->invalid('size_price_tables', 'Invalid size scope.');
        }
        $result = [];
        foreach (['key','label','size_code','group_id','match_token','scope_type'] as $key) {
            if (isset($scope[$key])) $result[$key] = $this->text($scope[$key], 180, 'size_price_tables');
        }
        return $result;
    }

    private function table(mixed $raw, string $path): array
    {
        if (!is_array($raw)) $this->invalid($path,'Invalid price table.');
        $headers = array_values(array_map(fn ($v) => $this->text($v,100,$path), $this->entries($raw['headers'] ?? [], $path, 21)));
        if ($headers === []) $headers = ['Quantity','Product price'];
        if (strtolower($headers[0]) !== 'quantity') $this->invalid($path,'The first column must contain quantities.');
        $column = filter_var($raw['highlight_column'] ?? 1, FILTER_VALIDATE_INT);
        if ($column === false || $column < 1 || $column >= count($headers)) $this->invalid($path,'Select a product unit-price column.');
        if (preg_match('/ship|delivery|remote|duty|total|saving|discount|%/i',$headers[$column])) $this->invalid($path,'The highlighted column must be the product unit price, not shipping, duty or a total.');
        $tierInputs = array_values($this->entries($raw['ranges'] ?? $raw['price_tiers'] ?? [], $path, 500));
        $ranges = $tiers = $rows = [];
        $previous = null;
        foreach (array_values($this->entries($raw['rows'] ?? [],$path,500)) as $n => $row) {
            if (!is_array($row) || count($row) > count($headers)) $this->invalid($path, 'A tier row does not match its columns.');
            $cells = array_values(array_map(fn ($v) => $this->text($v,140,$path), $row));
            $cells = array_pad($cells,count($headers),'');
            if (implode('',$cells) === '') continue;
            $range = $tierInputs[$n] ?? [];
            if (!is_array($range)) $this->invalid($path,'Invalid quantity range.');
            $from = $range['minimum_quantity'] ?? $range['min'] ?? null;
            $to = $range['maximum_quantity'] ?? $range['max'] ?? null;
            if ($from === null || $from === '') {
                if (($bounds=PriceTableUnitPrice::rangeFromLabel($cells[0])) !== null
                    && preg_match('/^([0-9,]+)/',trim($cells[0]),$leading) && (int)str_replace(',','',$leading[1])>=1) {
                    $from = $bounds['min']; $to = $bounds['max'];
                } else {
                    $this->invalid($path,'Enter a positive starting quantity for each tier.');
                }
            }
            $min = filter_var($from,FILTER_VALIDATE_INT);
            $max = $to === null || $to === '' ? null : filter_var($to,FILTER_VALIDATE_INT);
            if ($min === false || $min < 1 || $min > 2147483647 || $max === false || ($max !== null && ($max < $min || $max > 2147483647))) {
                $this->invalid($path,'Invalid tier quantity range.');
            }
            if ($ranges && ($previous === null || $min <= $previous)) $this->invalid($path,'Tier ranges must be in order and must not overlap.');
            if ($ranges && $min !== $previous + 1) $this->complete = false;
            $previous = $max;
            $label = $max === null ? $min.'+' : ($max === $min ? (string) $min : $min.'–'.$max);
            $cells[0] = $label;
            foreach ($headers as $i => $header) {
                if ($i === 0 || ($i !== $column && (!preg_match('/price|ship|deliver|remote|duty|cost|fee|amount/i',$header) || str_contains($header,'%')))) continue;
                if ($cells[$i] === '') { $this->complete = false; continue; }
                $cells[$i] = $this->money($cells[$i],$path);
            }
            if ($cells[$column] !== '') {
                $tiers[] = ['label'=>$label, 'min'=>$min, 'max'=>$max, 'unit'=>$cells[$column], 'compare_at'=>null, 'savings_label'=>null];
            }
            $ranges[] = ['minimum_quantity'=>$min, 'maximum_quantity'=>$max]; $rows[] = $cells;
        }
        if (!$rows) $this->complete = false;
        return ['headers'=>$headers,'rows'=>$rows,'ranges'=>$ranges,'price_tiers'=>$tiers,'highlight_column'=>$column,'note'=>$this->text($raw['note'] ?? '',2000,$path)];
    }

    private function money(mixed $value, string $key): string
    {
        $s = $this->text($value,40,$key);
        if (strcasecmp($s,'free')===0) return '0.00';
        $symbols=[MarketContext::symbol($this->currency),...match ($this->currency) {
            'USD'=>['$','US$'],'CAD'=>['C$','CA$'],'AUD'=>['A$','AU$'],'NZD'=>['NZ$'],'GBP'=>['£'],'EUR'=>['€'],default=>[],
        }];
        $prefix=implode('|',array_map(static fn ($symbol)=>preg_quote($symbol,'/'),array_unique($symbols)));
        // Use the same monetary cell conventions as the native grid: grouped numbers and optional
        // per-piece/unit suffix, but insist on the independently selected book currency and cents.
        if (!preg_match('/^(?:(?:'.$this->currency.'|'.$prefix.')\s*)?((?:\d{1,10}|\d{1,3}(?:,\d{3}){1,3}))(?:\.(\d{1,2}))?(?:\s*(?:\/|per)\s*(?:pc|pcs|piece|pieces|unit|item))?$/iuD', $s, $m)) {
            $this->invalid($key,'Enter a nonnegative amount in '.$this->currency.' with at most two decimal places.');
        }
        $whole=str_replace(',','',$m[1]);
        if (strlen($whole)>10) $this->invalid($key,'The amount exceeds the supported price limit.');
        return ((int)$whole).'.'.str_pad($m[2] ?? '',2,'0');
    }

    private function entries(mixed $v,string $key,int $limit): array
    {
        if (!is_array($v) || count($v)>$limit) $this->invalid($key,'Price-book input exceeds the supported size or has the wrong format.');
        return $v;
    }
    private function text(mixed $value,int $limit,string $key): string
    {
        if ($value === null) return '';
        if (!is_scalar($value) || is_bool($value) || mb_strlen((string)$value)>$limit) $this->invalid($key,'Invalid price-book field.');
        return trim((string)$value);
    }
    private function invalid(string $field,string $message): never
    {
        throw ValidationException::withMessages([$this->path.'.'.$field=>$message]);
    }
}
