<?php

namespace App\Models\modules;

use App\Models\Department;
use App\Models\modules\Employee;
use App\Models\User;
use App\Traits\HasApprovalPipeline;
use App\Traits\HasAutoCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fptk extends Model
{
    use HasApprovalPipeline, HasAutoCode, HasFactory;

    protected $table = 'fptks';

    protected string $autoCodePrefix = 'FPTK-';

    protected string $autoCodePattern = '{PREFIX}{YYYY}{MM}{DD}-{NUMBER}';

    protected int $autoCodePadLength = 4;

    protected string $autoCodeReset = 'daily';

    protected $fillable = [
        'code',
        'requisition_number',
        'request_date',
        'status',
        'requester_id',
        'requester_name',
        'requester_npk',
        'department_id',
        'department_name',
        'section_name',
        'cost_center',
        'requisition_objectives',
        'replacement_reason',
        'replaced_employee_id',
        'replaced_employee_name',
        'replaced_employee_npk',
        'evaluation_id',
        'apprenticeship_period',
        'manpower_plan',
        'position',
        'fulfillment_type',
        'employment_status',
        'job_level',
        'duration',
        'number_of_employee',
        'fulfillment_date',
        'min_education',
        'min_experience',
        'technical_skills',
        'soft_skills',
        'job_description',
        'acknowledged_by',
        'approval_workflow',
        'current_step',
        'total_steps',
        'reject_reason',
        'approved_spv_at',
        'approved_dept_head_at',
        'approved_hrd_at',
    ];

    protected $casts = [
        'request_date' => 'date',
        'fulfillment_date' => 'date',
        'apprenticeship_period' => 'boolean',
        'number_of_employee' => 'integer',
        'technical_skills' => 'array',
        'soft_skills' => 'array',
        'approval_workflow' => 'array',
        'current_step' => 'integer',
        'total_steps' => 'integer',
        'approved_spv_at' => 'datetime',
        'approved_dept_head_at' => 'datetime',
        'approved_hrd_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Fptk $fptk) {
            if (empty($fptk->requisition_number) && ! empty($fptk->code)) {
                $fptk->requisition_number = $fptk->code;
            }
        });
    }

    public function getApprovalTrxTable(): string
    {
        return 'fptks';
    }

    public function getApprovalCodePrefix(): string
    {
        return 'FPTK';
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function replacedEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'replaced_employee_id');
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(EmployeeEvaluation::class, 'evaluation_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FptkItem::class);
    }
}
