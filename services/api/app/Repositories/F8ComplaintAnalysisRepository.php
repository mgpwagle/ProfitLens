<?php
namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class F8ComplaintAnalysisRepository
{
    public function businessExists(string $workspace,string $business): bool
    { return DB::table('businesses')->where('workspace_id',$workspace)->where('id',$business)->where('status','ACTIVE')->exists(); }
    public function businessAccess(string $workspace,string $user): Collection
    { return DB::table('workspace_business_access')->where('workspace_id',$workspace)->where('user_id',$user)->pluck('business_id'); }
    public function cases(string $workspace,string $business): Collection
    { return DB::table('f8_complaint_cases')->where('workspace_id',$workspace)->where('business_id',$business)->orderByDesc('occurred_at')->limit(2000)->get(); }
    public function case(string $workspace,string $business,string $id): ?object
    { return DB::table('f8_complaint_cases')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->first(); }
    public function events(string $workspace,string $business,string $id): Collection
    { return DB::table('f8_complaint_case_events')->where('workspace_id',$workspace)->where('business_id',$business)->where('case_id',$id)->orderBy('created_at')->limit(1000)->get(); }
    public function sourceExists(string $workspace,string $business,string $source,?string $reference): bool
    { return DB::table('f8_complaint_cases')->where('workspace_id',$workspace)->where('business_id',$business)->where('source_type',$source)->where('source_reference',$reference)->exists(); }
    public function insertCase(array $attributes): void { DB::table('f8_complaint_cases')->insert($attributes); }
    public function insertEvent(array $attributes): void { DB::table('f8_complaint_case_events')->insert($attributes); }
    public function updateCase(string $workspace,string $business,string $id,array $attributes): int
    { return DB::table('f8_complaint_cases')->where('workspace_id',$workspace)->where('business_id',$business)->where('id',$id)->update($attributes); }
    public function transaction(callable $callback): mixed { return DB::transaction($callback); }
}
