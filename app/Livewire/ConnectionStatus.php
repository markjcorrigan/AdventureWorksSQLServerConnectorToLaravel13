<?php

namespace App\Livewire;

use App\Services\AdventureWorksConnector;
use Livewire\Component;

class ConnectionStatus extends Component
{
    public function render(AdventureWorksConnector $connector)
    {
        return view('livewire.connection-status', ['health' => $connector->health()]);
    }
}
