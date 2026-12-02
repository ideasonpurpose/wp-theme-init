<?php

class WP_REST_Response
{
    public $data;

    public function __construct($data = null)
    {
        $this->data = $data;
    }

    public function get_data()
    {
        return $this->data;
    }

    public function set_data($data)
    {
        $this->data = $data;
    }
}
