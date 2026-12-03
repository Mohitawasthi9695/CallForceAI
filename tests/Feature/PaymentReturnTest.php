<?php

it('returns successful checkouts to the frontend payment confirmation page', function () {
    config(['services.frontend_url' => 'http://localhost:5173/']);

    $this->get('/payment/success?session_id=cs_test_example')
        ->assertRedirect('http://localhost:5173/payment/success');
});

it('returns cancelled checkouts to the frontend payment cancellation page', function () {
    config(['services.frontend_url' => 'http://localhost:5173/']);

    $this->get('/payment/cancel')
        ->assertRedirect('http://localhost:5173/payment/cancel');
});
