<?php

namespace App\Providers;

use App\Repositories\Client\ClientInterface;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Provider\ProviderInterface;
use App\Repositories\Provider\ProviderRepository;
use App\Repositories\Ticket\TicketInterface;
use App\Repositories\Ticket\TicketRepository;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * The repositories the application receives by interface.
     *
     * @var array<class-string, class-string>
     */
    public $bindings = [
        ClientInterface::class => ClientRepository::class,
        ProviderInterface::class => ProviderRepository::class,
        TicketInterface::class => TicketRepository::class,
    ];
}
