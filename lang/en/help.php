<?php
// Language: English — status: complete — last modified: 2026-12-21
return [
    'help.toggle' => 'Help for this screen',
    'help.dashboard.title' => 'Dashboard — help',
    'help.dashboard.text' => 'The dashboard shows plant status at a glance: average OEE, running machines, orders in production and scrap rate. Machine states and alerts highlight urgent items; the charts show OEE over the last 7 days and scrap by reason.',
    'help.machines.title' => 'Machines — help',
    'help.machines.text' => 'The machine list shows every injection moulding machine with its status, current product and order, OEE, cycle time and shots today. Use search and the status filter to narrow the list. Add a new machine with the form above (admin), optionally with an immediate API token for its edge device; use Edit to change machine details.',
    'help.orders.title' => 'Orders — help',
    'help.orders.text' => 'Create a new production order by choosing a product, quantity, due date and priority. The list shows order progress, the assigned machine and the remaining quantity.',
    'help.production.title' => 'Production floor — help',
    'help.production.text' => 'The production floor shows the running order, product, tool and progress for each machine. Use the recording form to log good parts and scrap; order progress and the scrap Pareto update immediately.',
    'help.setup.title' => 'Setup Assistant — help',
    'help.setup.text' => 'Enter material, shot weight, wall thickness, flow length, screw diameter and clamp force to get T1 first-shot baseline parameters: metering stroke, cushion, V/P switchover, temperatures, cooling time and clamp force check. The defect advisor gives step-by-step advice with canonical defect codes; calculations can be saved in the browser and printed as a setup sheet.',
    'help.andon.title' => 'Andon board — help',
    'help.andon.text' => 'The Andon board is a live plant status view for big screens: per-machine status, OEE, cycle-time deviation from nominal and data freshness. Help calls can be started for supervisor, material, quality or maintenance; calls can be acknowledged and resolved, warn after 15 minutes and turn critical after 30. The page refreshes every 30 seconds.',
    'help.oee.title' => 'OEE loss breakdown and live Cpk — help',
    'help.oee.text' => 'This page calculates from existing data: OEE by machine and overall for shift, day or week periods, broken down by the Six Big Losses (breakdown, changeover, minor stops, speed loss, process scrap, startup scrap) with a loss Pareto. Downtime events can be recorded here. Live Cpk calculates process capability from measurements and machine cycle time, with capability bands and trend; the calculation basis and limits are stated honestly on the page.',
];
