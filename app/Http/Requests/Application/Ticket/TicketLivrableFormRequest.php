<?php

namespace App\Http\Requests\Application\Ticket;

use Illuminate\Foundation\Http\FormRequest;

class TicketLivrableFormRequest extends FormRequest
{
    /**
     * Only the delivery agent confirms a delivery (User::confirmsDeliveries()): the route's
     * can:ticket.delivery.confirm also lets a SuperAdmin through, who only authorizes it.
     */
    public function authorize(): bool
    {
        return $this->user()->confirmsDeliveries();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'ticket' => 'required|uuid',
            'date_end' => 'required|date|date_format:Y-m-d',
            'mode' => 'required|string',
            'info_client' => 'nullable|string',
            'notes' => 'nullable|string',
        ];
    }
}
