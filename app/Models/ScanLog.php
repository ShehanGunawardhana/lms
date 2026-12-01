<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ScanResult;
use App\Support\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $institution_id
 * @property int|null $student_id
 * @property int|null $session_id
 * @property int|null $token_id
 * @property ScanResult $result
 * @property string $station
 * @property int|null $scanned_by
 * @property string|null $raw_payload_hash
 * @property string|null $ip_address
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Institution|null $institution
 * @property-read Student|null $student
 * @property-read ClassSession|null $session
 * @property-read StudentToken|null $token
 * @property-read User|null $scannedBy
 */
class ScanLog extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'student_id',
        'session_id',
        'token_id',
        'result',
        'station',
        'scanned_by',
        'raw_payload_hash',
        'ip_address',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'result' => ScanResult::class,
        ];
    }

    /**
     * @return BelongsTo<Institution, $this>
     */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<ClassSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'session_id');
    }

    /**
     * @return BelongsTo<StudentToken, $this>
     */
    public function token(): BelongsTo
    {
        return $this->belongsTo(StudentToken::class, 'token_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function scannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }
}
