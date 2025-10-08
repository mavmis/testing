<?php

namespace exampractic_task\output;

use renderable;
use templatable;
use renderer_base;

class ticket_list implements renderable, templatable {
    protected $tickets;

    public function __construct($tickets) {
        $this->tickets = $tickets;
    }

    public function export_for_template(renderer_base $output) {
        $ticket_data = [];
        foreach ($this->tickets as $ticket) {
            $ticket_data[] = [
                'id' => $ticket->id,
                'name' => $ticket->name,
                'date' => userdate($ticket->timecreated)
            ];
        }
        return ['tickets' => $ticket_data];
    }
}
