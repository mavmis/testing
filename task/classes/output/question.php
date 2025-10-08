<?php

namespace exampractic_task\output;

use renderable;
use templatable;
use renderer_base;

class question implements renderable, templatable {
    protected $question;

    public function __construct($question) {
        $this->question = $question;
    }

    public function export_for_template(renderer_base $output) {
        return [
            'questiontext' => $this->question->questiontext,
            'answers' => $this->question->answers
        ];
    }
}
