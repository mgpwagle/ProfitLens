<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComplaintAnalysisTest extends TestCase
{
    use RefreshDatabase;

    public function test_complaints_work_with_f8_entitlement_alone_and_require_own_entitlement(): void
    {
        [$token,$workspace,$business]=$this->ownerAndBusiness('f8-independent@example.com');
        $url="/api/v1/workspace/businesses/{$business}";
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->getJson($url.'/complaints')->assertForbidden()->assertJsonPath('error.code','FEATURE_LOCKED');
        $this->enableF8($workspace);
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->postJson($url.'/complaints',$this->payload())->assertCreated()
            ->assertJsonPath('data.status','NEW')
            ->assertJsonPath('data.original_text','The product arrived broken and damaged.');
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->getJson($url.'/complaints')->assertOk()->assertJsonPath('data.count',1)
            ->assertJsonPath('data.cases.0.original_text',null);
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->getJson($url.'/complaint-dashboard')->assertOk()->assertJsonPath('data.total_cases',1);
    }

    public function test_case_original_text_is_preserved_and_status_workflow_is_audited(): void
    {
        [$token,$workspace,$business]=$this->ownerAndBusiness('f8-lifecycle@example.com');$this->enableF8($workspace);
        $base="/api/v1/workspace/businesses/{$business}/complaints";
        $created=$this->withToken($token)->withHeader('X-Workspace-ID',$workspace)->postJson($base,$this->payload())->assertCreated();
        $id=$created->json('data.id');
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->putJson($base.'/'.$id,['issue_category'=>'PRODUCT_QUALITY','owner_notes'=>'Owner reviewed'])
            ->assertOk()->assertJsonPath('data.original_text','The product arrived broken and damaged.');
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->postJson($base.'/'.$id.'/actions',['action'=>'ACKNOWLEDGED'])->assertOk();
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->postJson($base.'/'.$id.'/actions',['action'=>'RESOLVED','resolution_summary'=>'Replacement supplied'])->assertOk();
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->postJson($base.'/'.$id.'/actions',['action'=>'REOPENED'])->assertUnprocessable();
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->postJson($base.'/'.$id.'/actions',['action'=>'REOPENED','reason'=>'Customer reports the replacement is also damaged'])->assertOk();
        $detail=$this->withToken($token)->withHeader('X-Workspace-ID',$workspace)->getJson($base.'/'.$id)->assertOk();
        $this->assertSame('The product arrived broken and damaged.',$detail->json('data.case.original_text'));
        $this->assertGreaterThanOrEqual(5,count($detail->json('data.events')));
        $this->assertSame('REOPENED',$detail->json('data.case.status'));
    }

    public function test_csv_import_is_atomic_and_source_replay_is_rejected(): void
    {
        [$token,$workspace,$business]=$this->ownerAndBusiness('f8-csv@example.com');$this->enableF8($workspace);
        $url="/api/v1/workspace/businesses/{$business}/complaints/import";
        $csv="occurred_at,channel,original_text,source_reference\n".now()->toDateString().",EMAIL,The delivery was late,MSG-1\n";
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->post($url,['file'=>UploadedFile::fake()->createWithContent('complaints.csv',$csv)])
            ->assertCreated()->assertJsonPath('data.imported_count',1);
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->post($url,['file'=>UploadedFile::fake()->createWithContent('complaints.csv',$csv)])->assertStatus(409);
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/complaints")->assertOk()->assertJsonPath('data.count',1);
    }

    public function test_theme_insights_are_suppressed_below_five_cases_and_tenant_isolation_holds(): void
    {
        [$token,$workspace,$business,$user]=$this->ownerAndBusiness('f8-privacy@example.com');$this->enableF8($workspace);
        for($i=0;$i<4;$i++)$this->createCase($workspace,$business,$user,'Broken product '.$i);
        $this->withToken($token)->withHeader('X-Workspace-ID',$workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/complaint-dashboard")
            ->assertOk()->assertJsonPath('data.total_cases',4)->assertJsonPath('data.themes',[]);
        $other=$this->withToken($token)->postJson('/api/v1/workspaces',['name'=>'Other tenant','base_currency'=>'INR'])
            ->assertCreated()->json('data.workspace_id');
        $this->enableF8($other);
        $this->withToken($token)->withHeader('X-Workspace-ID',$other)
            ->getJson("/api/v1/workspace/businesses/{$business}/complaints")->assertNotFound();
    }

    private function payload():array{return ['occurred_at'=>now()->toIso8601String(),'channel'=>'EMAIL','original_text'=>'The product arrived broken and damaged.'];}
    private function createCase(string $workspace,string $business,string $user,string $text):void
    {
        DB::table('f8_complaint_cases')->insert(['id'=>(string)Str::uuid(),'workspace_id'=>$workspace,'business_id'=>$business,
            'source_type'=>'MANUAL','occurred_at'=>now(),'channel'=>'EMAIL','original_text'=>$text,'issue_category'=>'PRODUCT_QUALITY',
            'severity'=>'MEDIUM','status'=>'NEW','classification_label'=>'PRODUCT_QUALITY','classification_confidence'=>'0.8400',
            'classifier_version'=>'rules-v1','review_required'=>true,'created_by_user_id'=>$user,'created_at'=>now(),'updated_at'=>now()]);
    }
    private function enableF8(string $workspace):void
    {
        DB::table('workspace_feature_entitlements')->insert(['id'=>(string)Str::uuid(),'workspace_id'=>$workspace,
            'feature_key'=>'customer_complaint_analysis','enabled'=>true,'valid_from'=>null,'valid_until'=>null,'source'=>'TEST',
            'created_at'=>now(),'updated_at'=>now()]);
    }
    private function ownerAndBusiness(string $email):array
    {
        $user=$this->postJson('/api/v1/auth/register',['email'=>$email,'display_name'=>'F8 Owner','password'=>'a-very-long-secret-password'])
            ->assertCreated()->json('data.user.id');
        $token=$this->postJson('/api/v1/auth/login',['email'=>$email,'password'=>'a-very-long-secret-password'])->assertOk()->json('data.token');
        $workspace=$this->withToken($token)->postJson('/api/v1/workspaces',['name'=>'F8 Workspace','base_currency'=>'INR'])
            ->assertCreated()->json('data.workspace_id');
        $business=(string)Str::uuid();
        DB::table('businesses')->insert(['id'=>$business,'workspace_id'=>$workspace,'business_code'=>'MAIN',
            'legal_name'=>'F8 Business','timezone_name'=>'Asia/Kolkata','status'=>'ACTIVE','created_at'=>now()]);
        return [$token,$workspace,$business,(string)$user];
    }
}
