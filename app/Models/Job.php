<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;

class Job extends Model
{
    /** @use HasFactory<\Database\Factories\JobFactory> */
    
    use HasFactory, SoftDeletes;

    protected $table = 'job_listings';

    protected $fillable = ["title", "location", "salary", "description", "experience", "category"];

    public static array $categories = ["IT", "Finance", "Sales", "Marketing"]; 
    public static array $experience = ["entry", "intermediate", "senior"]; 

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function categoryRecord(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function locationRecord(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function employer() : BelongsTo {
        return $this->belongsTo(Employer::class);
    }

    public function jobApplications() : HasMany {
        return $this->hasMany(JobApplication::class);
    }

    // defining local query scope for job filtering 
    public function scopeFilter( Builder|QueryBuilder $query, $filters ) : Builder|QueryBuilder {
        return 
            $query
            // ->when($filters["search"] ?? null, function($query, $search){
            ->when(isset($filters["search"]), function($query) use ($filters) {
                $search = $filters["search"]; 
                $query->where(function($query) use ($search) {
                    $query
                    // ->where("title", "like", "%".$search."%")
                    ->where("title", "like", "%{$search}%")
                    ->orWhere("description", "like", "%".$search."%")
                    ->orWhereHas("employer", function ($query) use ($search){
                        $query->where("company_name", "like", "%".$search."%"); 
                    });
                }); 
            })
            // ->when($filters["min_salary"] ?? null, function($query, $minSalary) {
            ->when(isset($filters["min_salary"]), fn($query) => 
                $query->where("salary", ">=", $filters["min_salary"]) 
            )
            // ->when($filters["max_salary"] ?? null, function($query, $maxSalary) {
            ->when(isset($filters["max_salary"]), function($query) use ($filters) {
                $query->where("salary", "<=", $filters["max_salary"]);
            })->when($filters["experience"] ?? null, function($query, $experience) {
                $query->where("experience", $experience);
            })->when($filters["category"] ?? null, function($query, $category) {
                $query->where("category", $category);
            });
    } 

    public function hasUserApplied( User|int $user ) : bool {
        
        /*
        Breakdown  
        $this->where('id', $this->id) ==> Its gets the a job based on the ID of the current job model 
        */
        // return $this->where('id', $this->id)
        //     ->whereHas(
        //         'jobApplications', 
        //         fn($query) => $query->where('user_id', '=', $user->id ?? $user)
        //     )->exists(); 
        // we run ->exists() and not ->get() to return a bool type 

        return $this->jobApplications()
            ->where('user_id', $user instanceof User ? $user->getKey() : $user)
            ->exists();
    }

}
