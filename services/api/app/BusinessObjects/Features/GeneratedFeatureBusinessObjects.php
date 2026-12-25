<?php
namespace App\BusinessObjects\Features;
use App\BusinessObjects\AbstractFeatureBusinessObject;
/** One dedicated feature BO per product feature. */
final class F5EmployeeProductivityBusinessObject extends AbstractFeatureBusinessObject { protected function ownedTables(): array { return ["f5_staff_profiles","f5_staff_shifts","f5_staff_performance_events","f5_staff_targets"]; } }
