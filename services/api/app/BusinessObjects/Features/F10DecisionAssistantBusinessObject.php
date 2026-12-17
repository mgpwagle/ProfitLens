<?php

namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use App\BusinessObjects\TableBusinessObjectRegistry;
use App\Repositories\F10DecisionAssistantRepository;
use Illuminate\Support\Collection;

final class F10DecisionAssistantBusinessObject extends AbstractFeatureBusinessObject
{
    public function __construct(TableBusinessObjectRegistry $tables, private readonly F10DecisionAssistantRepository $repository) { parent::__construct($tables); }
    protected function ownedTables(): array { return ['f10_conversations','f10_messages','f10_feedback','f10_action_proposals','f10_usage_events']; }
    public function activeBusiness(string $w,string $b): bool { return $this->repository->activeBusiness($w,$b); }
    public function tableExists(string $t): bool { return $this->repository->tableExists($t); }
    public function sourceCount(string $t,string $w,string $b,string $d,string $f,string $to,?string $sc,?string $sv): int { return $this->repository->sourceCount($t,$w,$b,$d,$f,$to,$sc,$sv); }
    public function reserveQuota(string $w,string $b,string $u): array { return $this->repository->reserveQuota($w,$b,$u); }
    public function conversation(string $w,string $b,string $id): ?object { return $this->repository->conversation($w,$b,$id); }
    public function createConversation(string $w,string $b,string $u,string $id,string $q): void { $this->repository->createConversation($w,$b,$u,$id,$q); }
    public function persistAnswer(string $w,string $b,string $u,string $c,string $q,array $a,string $um,string $am): void { $this->repository->persistAnswer($w,$b,$u,$c,$q,$a,$um,$am); }
    public function proposalsForMessage(string $w,string $b,string $c,string $m): Collection { return $this->repository->proposalsForMessage($w,$b,$c,$m); }
    public function expenseSummary(string $w,string $b,string $f,string $t): Collection { return $this->repository->expenseSummary($w,$b,$f,$t); }
    public function complaintSummary(string $w,string $b,string $f,string $t): Collection { return $this->repository->complaintSummary($w,$b,$f,$t); }
    public function history(string $w,string $b): Collection { return $this->repository->history($w,$b); }
    public function messages(string $w,string $b,string $c): Collection { return $this->repository->messages($w,$b,$c); }
    public function assistantMessage(string $w,string $b,string $m): ?object { return $this->repository->assistantMessage($w,$b,$m); }
    public function saveFeedback(string $w,string $b,string $m,string $u,array $d): void { $this->repository->saveFeedback($w,$b,$m,$u,$d); }
    public function proposal(string $w,string $b,string $p): ?object { return $this->repository->proposal($w,$b,$p); }
    public function decideProposal(string $w,string $b,string $p,array $d): int { return $this->repository->decideProposal($w,$b,$p,$d); }
}
