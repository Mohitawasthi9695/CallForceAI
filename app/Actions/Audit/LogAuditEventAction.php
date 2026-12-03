<?php

namespace App\Actions\Audit;

use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LogAuditEventAction
{
    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $properties
     */
    public function execute(
        string $event,
        ?Model $subject = null,
        array $oldValues = [],
        array $newValues = [],
        array $properties = [],
        ?User $actor = null,
    ): AuditLog {
        return AuditLog::create([
            'actor_id' => ($actor ?? Auth::user())?->getAuthIdentifier(),
            'event' => $event,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $this->subjectLabel($subject),
            'old_values' => $this->sanitize($oldValues) ?: null,
            'new_values' => $this->sanitize($newValues) ?: null,
            'properties' => $this->sanitize($properties) ?: null,
        ]);
    }

    private function subjectLabel(?Model $subject): ?string
    {
        if (! $subject) {
            return null;
        }

        $name = $subject->getAttribute('name');

        return is_string($name) && $name !== ''
            ? $name
            : Str::headline(class_basename($subject)).' #'.$subject->getKey();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function sanitize(array $values): array
    {
        $sanitized = [];

        foreach ($values as $key => $value) {
            $normalizedKey = Str::snake((string) $key);

            if (preg_match('/(^|_)(password|secret|token|key|authorization|session|signature|email|phone|transfer_number)(_|$)/i', $normalizedKey)) {
                continue;
            }

            if (is_array($value)) {
                $value = $this->sanitize($value);
            }

            if ($value instanceof BackedEnum) {
                $value = $value->value;
            }

            if ($value instanceof DateTimeInterface) {
                $value = $value->format(DATE_ATOM);
            }

            if (is_scalar($value) || $value === null || is_array($value)) {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
