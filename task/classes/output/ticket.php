<?php

namespace exampractic_task\output;

use renderable;
use templatable;
use renderer_base;

class ticket implements renderable, templatable {
    protected $ticket;

    public function __construct($ticket) {
        $this->ticket = $ticket;
    }

    public function export_for_template(renderer_base $output) {
        return [
            'name' => $this->ticket->name,
            'description' => $this->ticket->description,
            'date' => userdate($this->ticket->timecreated)
        ];
    }
}
