<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

class TrainModel extends Command
{
    protected $signature = 'ml:train';

    protected $description = 'Trains the forecast model and loads it into the running ML service';

    public function handle(): int
    {
        // The ml folder sits next to backend
        $mlDir = base_path('../ml');
        $python = PHP_OS_FAMILY === 'Windows'
            ? $mlDir . '/.venv/Scripts/python.exe'
            : $mlDir . '/.venv/bin/python';

        if (! file_exists($python)) {
            $this->error("Python not found: {$python}");
            $this->line('Set up the virtual environment (.venv) in the ml folder first.');
            return self::FAILURE;
        }

        // 1) Train the model
        $this->info('1/2 Training the model...');
        $result = Process::path($mlDir)
            ->env(['PYTHONUTF8' => '1'])
            ->timeout(600)
            ->run([$python, '-m', 'src.train'], function (string $type, string $output) {
                $this->output->write($output);
            });

        if ($result->failed()) {
            $this->error('Training failed.');
            return self::FAILURE;
        }

        // 2) Load the new model into the running service
        $this->info('2/2 Loading the new model into the service...');
        try {
            $response = Http::timeout(30)->post(rtrim(config('services.ml.url'), '/') . '/reload');
        } catch (ConnectionException $e) {
            $this->warn('The ML service is not running. The model was saved and will load automatically when the service starts.');
            return self::SUCCESS;
        }

        if ($response->failed()) {
            $this->error('The service could not load the model: ' . ($response->json('detail') ?? $response->status()));
            return self::FAILURE;
        }

        $this->info('Tamam! Model: ' . $response->json('model') . ', veri: ' . $response->json('trained_until') . ' tarihine kadar');
        return self::SUCCESS;
    }
}