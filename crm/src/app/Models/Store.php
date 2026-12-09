<?php

namespace App\Models;

use App\Enums\StoreStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'external_store_id',
    'external_owner_id',
    'store_name',
    'timezone',
    'status',
    'starts_on',
    'ends_on',
])]
class Store extends Model
{
    use HasUuids;

    protected $attributes = [
        'status' => 'pending',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return [
            'status' => StoreStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /**
     * 서비스 기준 "오늘" (대시보드 집계, 필터 등 근사값 용도)
     */
    public static function serviceToday(): string
    {
        return now(config('app.service_timezone'))->toDateString();
    }

    /**
     * 이 매장에 적용할 타임존 (없으면 서비스 기본값)
     */
    public function effectiveTimezone(): string
    {
        return $this->timezone ?: config('app.service_timezone');
    }

        /**
     * 타임존에서 국가 코드 추출 (예: America/Toronto → CA)
     */
    public function countryCode(): ?string
    {
        $location = (new \DateTimeZone($this->effectiveTimezone()))->getLocation();
        $code = $location['country_code'] ?? null;

        return ($code && $code !== '??') ? $code : null;
    }

    /**
     * 국가 이름 (현재 언어 기준, 예: 캐나다)
     */
    public function countryName(): ?string
    {
        $code = $this->countryCode();

        return $code ? \Locale::getDisplayRegion('-' . $code, app()->getLocale()) : null;
    }

    /**
     * 이 매장 기준 "오늘" (접근 판단, 만료 표시 용도)
     */
    public function localToday(): string
    {
        return now($this->effectiveTimezone())->toDateString();
    }

    /**
     * 출결 서비스 접근 가능 여부
     * active + 시작일 <= 매장 기준 오늘 <= 만료일
     */
    public function canAccess(): bool
    {
        $today = $this->localToday();

        return $this->status === StoreStatus::Active
            && $this->starts_on !== null
            && $this->ends_on !== null
            && $this->starts_on->toDateString() <= $today
            && $this->ends_on->toDateString() >= $today;
    }

    /**
     * 이용 중이고 만료일이 아직 안 지났는지 (연장 판단용)
     */
    public function isInPeriod(): bool
    {
        return $this->status === StoreStatus::Active
            && $this->ends_on !== null
            && $this->ends_on->toDateString() >= $this->localToday();
    }

    /**
     * 화면 표시용 상태 (만료는 매장 기준으로 계산)
     */
    public function displayState(): string
    {
        if ($this->status === StoreStatus::Active && $this->ends_on?->toDateString() < $this->localToday()) {
            return 'expired';
        }

        return $this->status->value;
    }

    /**
     * 현재 이용 가능한 매장 (서비스 기준 근사값, 대시보드 집계용)
     */
    #[Scope]
    protected function accessible(Builder $query): void
    {
        $today = self::serviceToday();

        $query->where('status', StoreStatus::Active)
            ->where('starts_on', '<=', $today)
            ->where('ends_on', '>=', $today);
    }
}