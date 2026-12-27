<?php

namespace App\Utils\Ai;

/**
 * PosInnova: what the AI assistant knows about I-NNOVA POS itself — what it does and where things are — so it can
 * answer "how do I…" and point to the right screen, not only read figures. Only the parts of the modules this
 * business uses are given. Written in English for the model (it answers in the person's language).
 */
class SystemKnowledge
{
    public static function text(array $modules, array $settings = [])
    {
        $has = fn ($m) => in_array($m, $modules, true);
        $t = [];
        $t[] = 'I-NNOVA POS (PosInnova) is a point-of-sale and business management system used in Cameroon (prices in FCFA, English and French). Menus are on the left; the floating activity bubble (bottom right) holds reminders, the Reports shortcuts and this assistant.';
        $t[] = 'SELLING: Sell > POS (counter sales, payments by cash, mobile money, card, credit), Sell > All sales, Sell returns, Drafts and Quotations, Discounts. A sale can be edited or deleted only with permission; every change is logged.';
        $t[] = 'BUYING: Purchases > Add purchase records goods received with their PURCHASE PRICE — this is what profit is computed from (no purchase price = 100 % profit; a mistyped price = false loss). Purchase returns; Purchase requisitions; supplier payments from the purchase or Contacts > Suppliers > Pay.';
        $t[] = 'PRODUCTS: Products > List products / Add product (category, brand, unit, selling price, purchase price, ALERT QUANTITY for low-stock alerts, expiry). Update product price (bulk), Import products and opening stock, Selling price groups (wholesale, insured…), Units, Categories, Brands. Every price change is logged.';
        $t[] = 'STOCK: Stock transfers between locations; Stock adjustment to record stock lost (broken, expired, stolen) with a reason; Inventory count for stock-takes (then Reports > Quarterly stock control). Stock is taken from the oldest lot first (FIFO).';
        $t[] = 'CASH: each cashier opens a cash register at the start and closes it at the end, counting the cash; with Business settings > Control > "Blind cash count" the cashier counts without seeing the expected amount and any difference is recorded against them. Reports > Register report and Month-end & control show short/over.';
        $t[] = 'CONTACTS: Customers (credit, balances, groups) and Suppliers; Reports > Customer & Supplier report for who owes what.';
        if ($has('expenses')) {
            $t[] = 'EXPENSES: Expenses > Add expense, always with a category (rent, salaries, electricity…) so the accounts are right.';
        }
        $t[] = 'SETTINGS (admins): Settings > Business settings (tax, currency, Control: blind cash count and the discount level that counts as "large", Reminders on/off, AI assistant on/off), Business locations, Invoice settings, Payment methods; User management > Users and Roles (each role\'s permissions decide which menus and reports a person sees).';
        $t[] = 'REPORTS (Reports menu; each has a "How to use this report" button and Reports > How to use the reports explains them all): Month-end & control (checklist, deletions, edits after completion, large discounts, sales below cost, cash short, late entries, per-staff, Excel month pack for the accountant); Growth & planning (improving or not, rate per month, best months and days, rising/falling categories, brands and products, plan a month from past years); Business insights (where profit comes from, advice per category, best earners, low margin, money asleep, busiest hours); Financial summary (printable period summary); Profit / Loss; Stock to act on (what to reorder from real sales, what will expire before it sells); Stock report, Stock expiry, Product sell/purchase reports, Payments reports, Expense report, Tax report, Activity log (admins).';
        if ($has('hospital')) {
            $t[] = 'CLINIC (hospital module): Patients (register, file number, portal PIN), Check in patient, Doctor queue and My practice (each doctor\'s workspace), Consultations (examination forms, prescriptions), Laboratory and Imaging requests and results, Dispensary (prescriptions given from stock), Appointments (also online/WhatsApp booking), Patient accounts and payments, Insurance claims, Monthly plans (subscriptions), wards/theatre/maternity when used. Clinic reports: money received, income by doctor and service (billed), who owes us, insurers, waiting time, attendance, diagnoses, prescribed vs given, lab results.';
        }
        if ($has('hotel')) {
            $t[] = 'HOTEL: Hotel home (arrivals, departures, who owes), Room board, Calendar, Reservations (walk-in, group, from the website or WhatsApp: open the booking, check the deposit, press Confirm), check-in and check-out with one bill for the stay (restaurant, bar, pressing can be put on the room), Housekeeping, Guest requests, Night audit (closes the day and puts the night on each bill), Hotel reports (occupancy, police register, revenue), Hotel setup (room types and prices, rooms, settings, WhatsApp, Website: photos, words, opening hours, open or close the page). Reports > Dashboards > How the hotel is doing shows occupancy, each part of the house, the nights to come, profit. RESTAURANT AND BAR: Sell > POS; Open bills keep a table or a name open, order again and again, pay when leaving, or put it on the room.';
        }
        if ($has('accounting')) {
            $t[] = 'ACCOUNTING (SYSCOHADA books, posted automatically from sales, purchases, payments and expenses): Chart of accounts, Journal entries, Ledger check, Bank reconciliation, Fiscal years (close a month so nothing changes it), Year-end closing, Income & Expense (income that is not a sale), Budgets and Daybook; reports: Trial balance, Income statement, Balance sheet, General ledger, Cash flow, Receivables/Payables aging, Financial health, Budget vs actual.';
        }
        if ($has('payroll')) {
            $t[] = 'PAYROLL: salaries with Cameroon taxes and social charges, loans and advances, remittances, bank file.';
        }
        if ($has('pressing')) {
            $t[] = 'PRESSING (laundry): New order (pieces, service, ready day, a ticket), progress to ready, message to the customer, collection and payment or on the room bill; Pressing setup for the price of each piece and service.';
        }
        if ($has('gym')) {
            $t[] = 'GYM: Door (who may enter: members, day pass, guests of the hotel), Members and renewals, Gym setup for the passes and their prices.';
        }
        if ($has('halls')) {
            $t[] = 'HALLS (hire of a hall, garden or meeting room): Calendar, Bookings, New booking (date and part of the day, hall, extras like chairs or a generator, price). A quotation keeps nothing; Keep the date holds it some days without money; the advance confirms it; the refundable deposit is asked apart and given back after the event. When the event is over the bill is made by itself and takes the advance. On the page of a booking: receive money, discount, cancel (the house rule says what is kept), papers, WhatsApp messages, event sheet for the team. Halls setup: halls and prices (also weekend), extras and how many there are, the rules, the page where people ask for a date online.';
        }
        $t[] = 'REMINDERS in the bubble: customers who owe, suppliers to pay, products running out (judged from real sales even without an alert quantity), stock expiring before it sells, money being lost, cash short at closing, deletions, registers left open, month end.';

        return implode("\n", $t);
    }
}
