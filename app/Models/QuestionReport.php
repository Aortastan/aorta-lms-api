<?php

namespace App\Models;

use Ramsey\Uuid\Uuid;

use Illuminate\Database\Eloquent\Model;

class QuestionReport extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $primaryKey = 'uuid';

    const STATUS_PENDING = 'pending';
    const STATUS_ANSWERED = 'answered';
    const SOURCE_TYPES = ['tryout', 'posttest', 'quizzes'];

    protected $fillable = [
        'user_uuid',
        'question_uuid',
        'test_uuid',
        'source_type',
        'attempt_uuid',
        'content',
        'reply',
        'replied_by',
        'replied_at',
        'status',
    ];

    protected $hidden = [
        'id',
    ];

    protected $dates = [
        'replied_at',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_uuid', 'uuid');
    }

    public function question()
    {
        return $this->belongsTo(Question::class, 'question_uuid', 'uuid');
    }

    public function test()
    {
        return $this->belongsTo(Test::class, 'test_uuid', 'uuid');
    }

    public function replier()
    {
        return $this->belongsTo(User::class, 'replied_by', 'uuid');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->uuid = Uuid::uuid4()->toString();
        });
    }
}
