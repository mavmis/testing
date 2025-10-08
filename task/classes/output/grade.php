<?php

namespace exampractic_task\output;

use renderable;
use templatable;
use renderer_base;

class grade implements renderable, templatable {
    protected $grade;

    public function __construct($grade) {
        $this->grade = $grade;
    }

    public function export_for_template(renderer_base $output) {
        return [
            'userid' => $this->grade->userid,
            'finalgrade' => number_format($this->grade->finalgrade ?? 0, 1),
            'status' => $this->grade->status
        ];
    }
}
