<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TestCase extends Model
{
    use HasFactory;

    protected $fillable = [
        'subtask_id',
        'order_index',
        'name',
        'input_path',
        'expected_output_path',
        'input_size_bytes',
        'expected_output_size_bytes',
        'sha256_hash',
        'sample_input_preview',
        'sample_output_preview',
    ];

    protected function casts(): array
    {
        return [
            'order_index' => 'integer',
            'input_size_bytes' => 'integer',
            'expected_output_size_bytes' => 'integer',
        ];
    }

    public function subtask(): BelongsTo
    {
        return $this->belongsTo(Subtask::class);
    }

    public function readInput(): string
    {
        return (string) Storage::disk('local')->get($this->input_path);
    }

    public function readExpectedOutput(): string
    {
        return (string) Storage::disk('local')->get($this->expected_output_path);
    }

    public function deleteStoredFiles(): void
    {
        Storage::disk('local')->delete([$this->input_path, $this->expected_output_path]);
    }
}
