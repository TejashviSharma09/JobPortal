<?php
namespace App\Payments;

// Never attach a provider response (it may contain customer data or secrets).
final class GatewayFailure extends \RuntimeException {}
