<?php

namespace App\View\Components;

use App\Models\PartnerPlanner\PlannerProfile;
use Illuminate\View\Component;
use Illuminate\View\View;

class PartnerPlannerLayout extends Component
{
    public function __construct(public ?PlannerProfile $profile = null)
    {
    }

    public function render(): View
    {
        return view('layouts.partner-planner');
    }
}
