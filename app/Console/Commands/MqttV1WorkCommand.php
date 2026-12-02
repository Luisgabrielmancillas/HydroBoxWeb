<?php

namespace App\Console\Commands;

use App\Services\MqttV1\MqttOutboxWorker;
use App\Support\MqttV1\MqttContractException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

final class MqttV1WorkCommand extends Command implements Isolatable
{
    protected $signature = 'hydrobox:mqtt-v1-work
        {--once : Process one eligible batch and stop}
        {--sleep=1000 : Milliseconds between batches}
        {--max-iterations=0 : Stop after this many batches; zero means unlimited}';

    protected $description = 'Publish durable HydroBox MQTT v1 intents with QoS 1';

    public function handle(MqttOutboxWorker $worker): int
    {
        $sleep = filter_var($this->option('sleep'), FILTER_VALIDATE_INT);
        $maximum = filter_var($this->option('max-iterations'), FILTER_VALIDATE_INT);
        if ($sleep === false || $sleep < 50 || $sleep > 60000
            || $maximum === false || $maximum < 0 || $maximum > 1000000) {
            $this->error('Invalid worker limits.');

            return self::INVALID;
        }

        $iterations = 0;
        do {
            try {
                $summary = $worker->run();
            } catch (MqttContractException $exception) {
                $this->error($exception->errorCode);

                return self::FAILURE;
            }
            $iterations++;
            $this->line(json_encode($summary, JSON_THROW_ON_ERROR));
            if (($summary['disabled'] ?? false) || $this->option('once')) {
                break;
            }
            if ($maximum > 0 && $iterations >= $maximum) {
                break;
            }
            usleep($sleep * 1000);
        } while (true);

        return self::SUCCESS;
    }
}
