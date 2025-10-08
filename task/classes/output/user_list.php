<?php

namespace exampractic_task\output;

use renderable;
use templatable;
use renderer_base;

class user_list implements renderable, templatable {
    protected $users;

    public function __construct($users) {
        $this->users = $users;
    }

    public function export_for_template(renderer_base $output) {
        $user_data = [];
        foreach ($this->users as $user) {
            $user_data[] = [
                'id' => $user->id,
                'name' => fullname($user)
            ];
        }
        return ['users' => $user_data];
    }
}
