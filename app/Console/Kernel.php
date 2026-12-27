<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $env = config('app.env');
        $email = config('mail.username');

        // 'production' too: with APP_ENV=live some module providers load test factories in artisan (Faker is dev-only)
        if (in_array($env, ['live', 'production'])) {
            //Scheduling backup, specify the time when the backup will get cleaned & time when it will run.
            
            $schedule->command('backup:clean')->daily()->at('01:00');
            $schedule->command('backup:run')->daily()->at('01:30');


            //Schedule to create recurring invoices
            $schedule->command('pos:generateSubscriptionInvoices')->dailyAt('23:30');
            $schedule->command('pos:updateRewardPoints')->dailyAt('23:45');

            $schedule->command('pos:autoSendPaymentReminder')->dailyAt('8:00');

            $schedule->command('pos:generateRecurringExpense')->dailyAt('02:00');

            //PosInnova clinic: monthly plan invoices (also caught up at check-in)
            $schedule->command('clinic:bill-plans')->dailyAt('00:30');

            //PosInnova clinic: tomorrow's appointment reminders on WhatsApp, from each clinic's reminder time
            $schedule->command('clinic:whatsapp-reminders')->everyTenMinutes()->withoutOverlapping(30);

            //PosInnova hospital: bed days of the patients in hospital (each day once; pages and discharge catch up too)
            $schedule->command('hospital:post-bed-days')->hourlyAt(5)->withoutOverlapping(30);

            //PosInnova hotel: close yesterday at each hotel's audit time, if nobody did it by hand
            $schedule->command('hotel:night-audit')->everyFifteenMinutes()->withoutOverlapping(30);

            //PosInnova pressing: WhatsApp reminder for clothes ready and not collected
            $schedule->command('pressing:reminders')->hourly()->withoutOverlapping(30);

            //PosInnova gym: WhatsApp reminder before a membership ends, and after it lapsed
            $schedule->command('gym:reminders')->hourly()->withoutOverlapping(30);

            //PosInnova halls: options that ended, bills of the events that are over, the rest to pay
            $schedule->command('halls:daily')->hourlyAt(10)->withoutOverlapping(30);

            //PosInnova halls: options that ended, bills of the events that are over, the rest to pay
            $schedule->command('halls:daily')->hourlyAt(10)->withoutOverlapping(30);

            //PosInnova accounting: post anything the observers missed and retry failed postings
            $schedule->command('ledger:sync')->everyFiveMinutes()->withoutOverlapping(30);

            //PosInnova online channels: E-Ride catalogue changes, order messages and the heartbeat (POS only calls out)
            $schedule->command('channel:sync')->everyMinute()->withoutOverlapping(10);

            //PosInnova: Mobile Money payments of the businesses' subscriptions whose notice never arrived
            $schedule->command('subscriptions:check-payments')->everyMinute()->withoutOverlapping(10);
            // and the businesses whose plan of the other level (Lite, Plus) starts today
            $schedule->command('plans:apply')->hourly()->withoutOverlapping(10);

            //PosInnova → diocesan console (EdutrustPay): each connected business pushes its signed monthly
            //report, daybook and budget sheet (unchanged months skipped), delivered from an outbox with
            //retries, and says "still here" each morning. No-ops for businesses not connected.
            $schedule->call(fn () => \App\EdutrustPay\SchedulerPulse::beat())->everyMinute()->name('edutrustpay-pulse');
            // with the month under way (contract 1.10 days): yesterday reaches the console at the 03:20 flush
            $schedule->command('edutrustpay:report --months=3 --with-current')->dailyAt('03:10')->withoutOverlapping(60);
            $schedule->command('edutrustpay:flush')->hourlyAt(20)->withoutOverlapping(30);
            $schedule->command('edutrustpay:heartbeat')->dailyAt('05:30');
            $schedule->command('edutrustpay:indicators')->dailyAt('02:50')->withoutOverlapping(30);
            // shops of one owner, each on its own install: goods moved between them, the day's figures and the stock list
            $schedule->command('edutrustpay:trade')->everyTwoMinutes()->withoutOverlapping(10);
            // the two demonstration furniture shops, where they exist, carry on selling during the day
            $schedule->command('innova:demo-furniture --keep')->hourlyAt(7)->between('8:00', '19:30')->withoutOverlapping(50);

        }

        if ($env === 'demo') {
            //IMPORTANT NOTE: This command will delete all business details and create dummy business, run only in demo server.
            $schedule->command('pos:dummyBusiness')
                    ->cron('0 */3 * * *')
                    //->everyThirtyMinutes()
                    ->emailOutputTo($email);
        }
    }

    /**
     * Register the Closure based commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }
}
