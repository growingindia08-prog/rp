<?php
/**
 * Base data + demo data seeding.
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

function seed_base_data(PDO $pdo): void
{
    $driver = $GLOBALS['__db_driver'] ?? 'mysql';

    // ---------- Statuses ----------
    $statuses = [
        ['New', '#6366f1', 1],
        ['Cold', '#0ea5e9', 2],
        ['Warm', '#f59e0b', 3],
        ['Hot', '#ef4444', 4],
        ['Prospect', '#8b5cf6', 5],
        ['Expected Closing', '#14b8a6', 6],
        ['Closed', '#64748b', 7],
        ['Active', '#22c55e', 8],
        ['Completed', '#10b981', 9],
    ];
    $count = (int)$pdo->query("SELECT COUNT(*) FROM statuses")->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare("INSERT INTO statuses (name, color, sort_order) VALUES (?,?,?)");
        foreach ($statuses as $s) $stmt->execute($s);
    }

    // ---------- Default settings ----------
    $defaults = [
        'app_name'                 => (string)cfg('app_name', 'RP Master CRM'),
        'demo_mode'                => cfg('demo_mode', true) ? '1' : '0',
        'editor_all_clients'       => '1',
        'final_status'             => 'Completed',
        'network_lock_enabled'     => cfg('network_lock.enabled', false) ? '1' : '0',
        'network_allowed_prefixes' => (string)cfg('network_lock.allowed_prefixes', ''),
        'smtp_enabled'             => cfg('smtp.enabled', false) ? '1' : '0',
        'smtp_host'                => (string)cfg('smtp.host', ''),
        'smtp_port'                => (string)cfg('smtp.port', '587'),
        'smtp_secure'              => (string)cfg('smtp.secure', 'tls'),
        'smtp_username'            => (string)cfg('smtp.username', ''),
        'smtp_password'            => (string)cfg('smtp.password', ''),
        'smtp_from'                => (string)cfg('smtp.from', 'no-reply@localhost'),
        'smtp_from_name'           => (string)cfg('smtp.from_name', 'RP Master CRM'),
    ];
    $ignore = $driver === 'mysql' ? 'INSERT IGNORE INTO' : 'INSERT OR IGNORE INTO';
    $stmt = $pdo->prepare("{$ignore} settings (key_name, value) VALUES (?,?)");
    foreach ($defaults as $k => $v) {
        $stmt->execute([$k, $v]);
    }

    // ---------- First admin ----------
    $users = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($users === 0) {
        $insert = $pdo->prepare("INSERT INTO users (username, mobile, email, userid, password_hash, role, status, last_seen, created_at)
            VALUES (?,?,?,?,?,?,?,?,?)");
        $insert->execute([
            'Rahul Patel', '9825012345', 'admin@rpmaster.com', 'admin',
            password_hash('Admin@123', PASSWORD_DEFAULT), 'Admin', 'Offline', null, now(),
        ]);
    }
}

function seed_demo_data(PDO $pdo): void
{
    // Demo already seeded?
    try {
        if ((int)$pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn() > 0) return;
    } catch (Throwable $e) { return; }

    $driver = $GLOBALS['__db_driver'] ?? 'mysql';
    mt_srand(20261019);

    /* ---------------- Users ---------------- */
    // v2.3 role ladder: Admin · Manager · Technical · HR · Team Leader · Team Member
    $userRows = [
        ['Rahul Patel',   '9825012345', 'admin@rpmaster.com',   'admin',        'Admin@123',  'Admin',        'Active'],
        ['Priya Shah',    '9825023456', 'priya@rpmaster.com',   'priya.editor', 'Editor@123', 'Manager',      'Active'],
        ['Amit Mehta',    '9825034567', 'amit@rpmaster.com',    'amit.mehta',   'User@123',   'Team Leader',  'Active'],
        ['Sneha Joshi',   '9825045678', 'sneha@rpmaster.com',   'sneha.joshi',  'User@123',   'Team Member',  'Active'],
        ['Rohan Desai',   '9825056789', 'rohan@rpmaster.com',   'rohan.desai',  'User@123',   'HR',           'Active'],
        ['Kavya Nair',    '9825067890', 'kavya@rpmaster.com',   'kavya.nair',   'User@123',   'Team Member',  'Active'],
        ['Vikram Singh',  '9825078901', 'vikram@rpmaster.com',  'vikram.singh', 'User@123',   'Team Member',  'Active'],
        ['Neha Trivedi',  '9825089012', 'neha@rpmaster.com',    'neha.trivedi', 'User@123',   'Technical',    'Offline'],
    ];
    $userIds = [];
    $existingUsers = [];
    foreach ($pdo->query("SELECT id, userid FROM users")->fetchAll() as $u) {
        $existingUsers[$u['userid']] = (int)$u['id'];
    }
    $insertUser = $pdo->prepare("INSERT INTO users (username, mobile, email, userid, password_hash, role, status, last_seen, created_at) VALUES (?,?,?,?,?,?,?,?,?)");
    foreach ($userRows as $i => $u) {
        if (isset($existingUsers[$u[3]])) {
            $userIds[] = $existingUsers[$u[3]];
            continue;
        }
        $lastSeen = $u[6] === 'Active' ? date('Y-m-d H:i:s', time() - mt_rand(1, 40) * 60) : date('Y-m-d H:i:s', time() - mt_rand(2, 30) * 3600);
        $insertUser->execute([
            $u[0], $u[1], $u[2], $u[3], password_hash($u[4], PASSWORD_DEFAULT), $u[5], $u[6], $lastSeen,
            date('Y-m-d H:i:s', strtotime('-' . (80 + $i * 5) . ' days')),
        ]);
        $userIds[] = (int)$pdo->lastInsertId();
    }

    $salesUsers = [$userIds[2], $userIds[3], $userIds[4], $userIds[5], $userIds[6], $userIds[7], $userIds[1]];
    $adminId = $userIds[0];

    /* ---------------- Demo team (TL = Amit) ---------------- */
    try {
        if ((int)$pdo->query("SELECT COUNT(*) FROM teams")->fetchColumn() === 0) {
            $pdo->prepare("INSERT INTO teams (team_name, leader_id, description, status, created_at) VALUES (?,?,?,?,?)")
                ->execute(['Sales Team A', $userIds[2], 'Field sales team', 'Active', now()]);
            $teamId = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE users SET team_id = ?, team_leader_id = ? WHERE id IN (?,?,?)")
                ->execute([$teamId, $userIds[2], $userIds[2], $userIds[3], $userIds[6]]);
        }
    } catch (Throwable $e) { /* table abhi nahi */ }

    /* ---------------- Clients ---------------- */
    $clientSeed = [
        ['Kunal Shah', 'Shah Textiles Pvt Ltd', '9426011111', 'kunal@shahtextiles.in', 'Gujarat', 'Ahmedabad', 'Growth Plan · ₹60,000 / year'],
        ['Meera Iyer', 'Bluewave Logistics', '9845122222', 'meera@bluewavelogistics.com', 'Tamil Nadu', 'Chennai', 'Starter Plan · ₹25,000 / year'],
        ['Arjun Kapoor', 'Kapoor Steel Traders', '9811033333', 'arjun@kapoorsteel.in', 'Delhi', 'Rohini', 'Enterprise Plan · ₹1,20,000 / year'],
        ['Pooja Shah', 'Craftora Handicrafts', '9725044444', 'pooja@craftora.co.in', 'Gujarat', 'Rajkot', 'Starter Plan · ₹25,000 / year'],
        ['Rakesh Gupta', 'Gupta Pharma Distributors', '9930055555', 'rakesh@guptapharma.in', 'Maharashtra', 'Mumbai', 'Growth Plan · ₹60,000 / year'],
        ['Ananya Nair', 'Nair Ayurveda Clinic', '9847066666', 'ananya@nairayurveda.com', 'Kerala', 'Kochi', 'Starter Plan · ₹25,000 / year'],
        ['Siddharth Rao', 'Rao Infotech Solutions', '9900777777', 'sid@raoinfotech.com', 'Karnataka', 'Bengaluru', 'Enterprise Plan · ₹1,20,000 / year'],
        ['Ritu Agarwal', 'Agarwal Jewellers', '9829088888', 'ritu@agarwaljewellers.in', 'Rajasthan', 'Jaipur', 'Growth Plan · ₹60,000 / year'],
        ['Farhan Khan', 'Khan Motors', '9867099999', 'farhan@khanmotors.in', 'Maharashtra', 'Pune', 'Growth Plan · ₹60,000 / year'],
        ['Deepa Menon', 'Menon Interiors', '9895101010', 'deepa@menoninteriors.com', 'Kerala', 'Thiruvananthapuram', 'Starter Plan · ₹25,000 / year'],
        ['Nikhil Bhatt', 'Bhatt Construction Co.', '9879111111', 'nikhil@bhattconstruction.in', 'Gujarat', 'Vadodara', 'Enterprise Plan · ₹1,20,000 / year'],
        ['Sanya Verma', 'Verma Fashion Studio', '9810121212', 'sanya@vermafashion.in', 'Haryana', 'Gurugram', 'Starter Plan · ₹25,000 / year'],
        ['Harish Patel', 'Patel Agro Industries', '9925131313', 'harish@patelagro.com', 'Gujarat', 'Mehsana', 'Growth Plan · ₹60,000 / year'],
        ['Ishita Bose', 'Bose Digital Media', '9831141414', 'ishita@bosedigital.in', 'West Bengal', 'Kolkata', 'Growth Plan · ₹60,000 / year'],
        ['Manoj Yadav', 'Yadav Sweets & Caterers', '9452151515', 'manoj@yadavsweets.in', 'Uttar Pradesh', 'Lucknow', 'Starter Plan · ₹25,000 / year'],
        ['Trupti Desai', 'Desai Dental Care', '9823161616', 'trupti@desaidental.com', 'Gujarat', 'Surat', 'Starter Plan · ₹25,000 / year'],
        ['Abhishek Jain', 'Jain Solar Energy', '9826171717', 'abhishek@jainsolar.in', 'Gujarat', 'Gandhinagar', 'Enterprise Plan · ₹1,20,000 / year'],
        ['Lakshmi Reddy', 'Reddy Foods Pvt Ltd', '9848181818', 'lakshmi@reddyfoods.com', 'Telangana', 'Hyderabad', 'Growth Plan · ₹60,000 / year'],
        ['Sameer Kulkarni', 'Kulkarni Auto Hub', '9822191919', 'sameer@kulkarniauto.in', 'Maharashtra', 'Nagpur', 'Starter Plan · ₹25,000 / year'],
        ['Ritika Sharma', 'Sharma Coaching Classes', '9818202020', 'ritika@sharmacoaching.in', 'Punjab', 'Ludhiana', 'Starter Plan · ₹25,000 / year'],
        ['Vivek Mishra', 'Mishra Hardware', '9415212121', 'vivek@mishrahardware.in', 'Madhya Pradesh', 'Indore', 'Starter Plan · ₹25,000 / year'],
        ['Aliya Sheikh', 'Sheikh Exports', '9725222222', 'aliya@sheikhexports.com', 'Gujarat', 'Surat', 'Enterprise Plan · ₹1,20,000 / year'],
        ['Prakash Pandey', 'Pandey Travels', '9936232323', 'prakash@pandeytravels.in', 'Uttar Pradesh', 'Varanasi', 'Starter Plan · ₹25,000 / year'],
        ['Shreya Kulkarni', 'GreenLeaf Organics', '9820242424', 'shreya@greenleaf.in', 'Maharashtra', 'Nashik', 'Growth Plan · ₹60,000 / year'],
        ['Daniel Dsouza', 'Dsouza Marine Services', '9823252525', 'daniel@dsouzamarine.com', 'Goa', 'Panaji', 'Growth Plan · ₹60,000 / year'],
        ['Rupal Thakkar', 'Thakkar Realty', '9824262626', 'rupal@thakkarrealty.in', 'Gujarat', 'Ahmedabad', 'Enterprise Plan · ₹1,20,000 / year'],
        ['Suresh Pillai', 'Pillai Textile Mills', '9944272727', 'suresh@pillaimills.com', 'Tamil Nadu', 'Coimbatore', 'Growth Plan · ₹60,000 / year'],
        ['Ayesha Ansari', 'Ansari Beauty Studio', '9826282828', 'ayesha@ansaribeauty.in', 'Maharashtra', 'Thane', 'Starter Plan · ₹25,000 / year'],
        ['Gaurav Saxena', 'Saxena Electricals', '9839292929', 'gaurav@saxenaelectricals.in', 'Uttar Pradesh', 'Noida', 'Starter Plan · ₹25,000 / year'],
        ['Tanvi Joshi', 'Joshi Consulting', '9827303030', 'tanvi@joshiconsulting.in', 'Gujarat', 'Ahmedabad', 'Growth Plan · ₹60,000 / year'],
    ];

    $statusFlow = [
        'New'              => 'New',
        'Cold'             => 'Cold',
        'Warm'             => 'Warm',
        'Hot'              => 'Hot',
        'Prospect'         => 'Prospect',
        'Expected Closing' => 'Expected Closing',
        'Closed'           => 'Closed',
        'Active'           => 'Active',
        'Completed'        => 'Completed',
    ];
    $statuses = array_values($statusFlow);
    $remarksPool = [
        'New'              => ['Lead received from website enquiry form.', 'Client ne pricing details maangi hain.', 'First intro call scheduled kiya gaya.'],
        'Cold'             => ['Budget ka issue hai, 3 mahine baad follow-up.', 'Abhi dusre vendor ke saath chal rahe hain.', 'Reply slow hai, reminder bheja gaya.'],
        'Warm'             => ['Demo dekh liya, proposal ka wait hai.', 'Requirement document share kiya client ne.', 'Pricing par negotiation chal rahi hai.'],
        'Hot'              => ['Ready to sign, agreement draft bheja.', 'Advance payment ka plan discuss hua.', 'Management approval final stage me hai.'],
        'Prospect'         => ['Trial account setup kar diya gaya.', 'Onboarding call complete hui.', 'Quarterly targets discuss kiye.'],
        'Expected Closing' => ['PO issue hone wala hai is week.', 'Legal team contract review kar rahi hai.', 'Payment terms final ho gaye hain.'],
        'Closed'           => ['Deal closed — onboarding next week.', 'Agreement signed and archived.', 'Client ne advance receive kar liya.'],
        'Active'           => ['Monthly support call completed.', 'Renewal discussion start ki.', 'New requirement add hui hai.'],
        'Completed'        => ['Project successfully delivered.', 'Final feedback received — 5/5.', 'Handover done, case study pending.'],
    ];

    $insertClient = $pdo->prepare("INSERT INTO clients (client_name, company_name, mobile, email, state, city, plan, assigned_user_id, portal_userid, portal_password, status, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $insertRemark = $pdo->prepare("INSERT INTO client_remarks (client_id, status, remark, remark_date, remark_time, created_by, created_at) VALUES (?,?,?,?,?,?,?)");
    $insertCollection = $pdo->prepare("INSERT INTO collections (client_id, company_name, client_name, mobile, plan, amount, collection_date, user_id, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)");

    $clients = [];
    foreach ($clientSeed as $i => $c) {
        [$name, $company, $mobile, $email, $state, $city, $plan] = $c;
        $assigned = $salesUsers[$i % count($salesUsers)];
        $createdDaysAgo = mt_rand(3, 120);
        $created = date('Y-m-d H:i:s', strtotime("-{$createdDaysAgo} days " . mt_rand(9, 18) . ' hours'));
        $finalStatus = $statuses[$i % count($statuses)];

        $portalUser = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $name)) . '.' . (100 + $i);

        $insertClient->execute([
            $name, $company, $mobile, $email, $state, $city, $plan, $assigned,
            $portalUser, 'Client@123', $finalStatus, $created, $created,
        ]);
        $clientId = (int)$pdo->lastInsertId();

        // Remarks — status journey, latest = finalStatus
        $flowIndex = array_search($finalStatus, $statuses, true);
        $journey = [];
        if ($flowIndex > 0 && mt_rand(0, 3) > 0) {
            $start = max(0, $flowIndex - mt_rand(1, 3));
            for ($s = $start; $s < $flowIndex; $s++) $journey[] = $statuses[$s];
        }
        $journey[] = $finalStatus;

        $remarkDays = max(2, min($createdDaysAgo, mt_rand(count($journey) + 1, 30)));
        $dayCursor = $createdDaysAgo;
        foreach ($journey as $idx => $st) {
            $dayCursor = max(0, $dayCursor - max(1, (int)floor($remarkDays / max(1, count($journey)))));
            $remarkDate = date('Y-m-d', strtotime("-{$dayCursor} days"));
            $remarkTime = sprintf('%02d:%02d', mt_rand(9, 19), mt_rand(0, 59));
            $pool = $remarksPool[$st] ?? ['Follow-up done.'];
            $insertRemark->execute([
                $clientId, $st, $pool[array_rand($pool)], $remarkDate, $remarkTime,
                mt_rand(0, 1) ? $assigned : $adminId, $remarkDate . ' ' . $remarkTime . ':00',
            ]);
        }
        $clients[] = ['id' => $clientId, 'user' => $assigned, 'row' => $c, 'status' => $finalStatus, 'created' => $created];
    }

    /* ---------------- Collections ---------------- */
    $amountForPlan = function (string $plan): float {
        if (stripos($plan, 'Enterprise') !== false) return 120000;
        if (stripos($plan, 'Growth') !== false) return 60000;
        return 25000;
    };
    $paymentStages = [1, 0.5, 0.25, 0.2];

    $collectionClients = array_slice($clients, 0, 24);
    foreach ($collectionClients as $idx => $cl) {
        $amt = $amountForPlan($cl['row'][6]);
        $payments = $paymentStages[$idx % count($paymentStages)];
        $paymentAmount = round($amt * $payments);
        $daysAgo = [0, 0, 1, 2, 3, 5, 7, 10, 14, 21, 30, 45, 60, 75, 90, 110, 150, 190, 20, 8, 4, 35, 55, 100][$idx] ?? mt_rand(0, 120);
        $date = date('Y-m-d', strtotime("-{$daysAgo} days"));
        if ($daysAgo === 0 && $idx % 3 === 0) $date = today();
        $insertCollection->execute([
            $cl['id'], $cl['row'][1], $cl['row'][0], $cl['row'][2], $cl['row'][6], $paymentAmount, $date,
            $cl['user'], $cl['user'], $date . ' 11:' . str_pad((string)mt_rand(0, 59), 2, '0', STR_PAD_LEFT) . ':00',
        ]);
        // Kuch clients ke 2 payments
        if ($idx % 5 === 0) {
            $date2 = date('Y-m-d', strtotime('-' . ($daysAgo + 30) . ' days'));
            $insertCollection->execute([
                $cl['id'], $cl['row'][1], $cl['row'][0], $cl['row'][2], $cl['row'][6],
                round($amt * ($payments / 2)), $date2, $cl['user'], $cl['user'],
                $date2 . ' 15:20:00',
            ]);
        }
    }

    /* ---------------- Attendance ---------------- */
    $insertAtt = $pdo->prepare("INSERT INTO attendance (user_id, att_date, day_name, in_time, out_time, status, note, created_at) VALUES (?,?,?,?,?,?,?,?)");
    $todayDone = false;
    foreach ($userIds as $ui => $uid) {
        for ($d = 45; $d >= 1; $d--) {
            $date = date('Y-m-d', strtotime("-{$d} days"));
            $dow = date('N', strtotime($date)); // 1=Mon, 7=Sun
            if ($dow === 7) {
                if (mt_rand(0, 4) !== 0) continue; // Sunday mostly off
            }
            $roll = mt_rand(1, 100);
            if ($roll <= 6) {
                $insertAtt->execute([$uid, $date, date('D', strtotime($date)), null, null, 'Absent', 'Not informed', $date . ' 20:00:00']);
                continue;
            }
            if ($roll <= 13) {
                $insertAtt->execute([$uid, $date, date('D', strtotime($date)), null, null, 'Leave', 'Approved leave', $date . ' 10:00:00']);
                continue;
            }
            // Present with in/out
            $late = mt_rand(0, 100) <= 28;
            $early = mt_rand(0, 100) <= 18;
            $inMin = $late ? mt_rand(605, 700) : mt_rand(560, 600);   // 9:20 - 11:40 / before 10
            $outMin = $early ? mt_rand(1010, 1085) : mt_rand(1095, 1180); // 16:50-18:05 / 18:15-19:40
            $in = sprintf('%02d:%02d', intdiv($inMin, 60), $inMin % 60);
            $out = sprintf('%02d:%02d', intdiv($outMin, 60), $outMin % 60);
            $note = $late ? 'Late arrival' : ($early ? 'Left early' : '');
            $insertAtt->execute([$uid, $date, date('D', strtotime($date)), $in, $out, 'Present', $note, $date . ' ' . $in . ':00']);
        }
        // Aaj ki attendance (sirf kuch users) — ek user ka ek hi row
        if ($ui === 3) {
            $insertAtt->execute([$uid, today(), date('D'), null, null, 'Leave', 'Personal leave', now()]);
        } elseif ($ui <= 4) {
            $in = $ui === 0 ? '09:52' : ($ui === 2 ? '10:38' : '09:41');
            $insertAtt->execute([$uid, today(), date('D'), $in, null, 'Present', '', now()]);
        }
    }

    /* ---------------- Events ---------------- */
    $eventRows = [
        ['Client demo — Shah Textiles', date('Y-m-d', strtotime('-1 day')), '11:00', 'Kunal Shah ke saath product demo. Zoom link share karna hai.', '#6366f1', $adminId],
        ['Team review meeting', today(), '10:30', 'Weekly sales review + target planning.', '#0ea5e9', $adminId],
        ['Follow-up — Bluewave Logistics', today(), '15:00', 'Proposal ka status check karna hai.', '#f59e0b', $userIds[1]],
        ['Priya ke saath content planning', today(), '17:30', 'November ke social posts finalize karna.', '#8b5cf6', $userIds[1]],
        ['Payment reminder calls', date('Y-m-d', strtotime('+1 day')), '11:15', 'Pending collections ke liye 5 clients ko call.', '#ef4444', $adminId],
        ['New joinee onboarding', date('Y-m-d', strtotime('+2 days')), '09:30', 'HR documentation + CRM training.', '#14b8a6', $adminId],
        ['Quarterly target review', date('Y-m-d', strtotime('+4 days')), '16:00', 'Q3 numbers + Q4 projections.', '#22c55e', $userIds[1]],
        ['Diwali client greetings', date('Y-m-d', strtotime('+6 days')), '12:00', 'Top 20 clients ko greeting cards bhejne hain.', '#f97316', $userIds[0]],
    ];
    $insertEvent = $pdo->prepare("INSERT INTO events (title, event_date, event_time, note, color, created_by, created_at) VALUES (?,?,?,?,?,?,?)");
    foreach ($eventRows as $ev) {
        $insertEvent->execute([$ev[0], $ev[1], $ev[2], $ev[3], $ev[4], $ev[5], $ev[1] . ' ' . $ev[2] . ':00']);
    }

    /* ---------------- Chats ---------------- */
    $insertChat = $pdo->prepare("INSERT INTO chats (sender_id, receiver_id, message, is_read, created_at) VALUES (?,?,?,?,?)");
    $conversations = [
        [$adminId, $userIds[1], [
            ['Priya: Sir, Shah Textiles ka proposal ready hai.', 0, 26],
            ['Admin: Great! Mujhe 5 baje tak bhej do review ke liye.', 0, 24],
            ['Priya: Sure sir, send kar rahi hoon.', 0, 22],
        ]],
        [$adminId, $userIds[2], [
            ['Admin: Amit, Bluewave ka follow-up kya status hai?', 0, 180],
            ['Amit: Client ne kal ka time diya hai, 3 PM.', 1, 176],
            ['Admin: Perfect, demo link bhej dena.', 1, 170],
        ]],
        [$adminId, $userIds[3], [
            ['Sneha: Sir, aaj ki attendance update kar di.', 1, 300],
            ['Admin: Thanks Sneha. Collections bhi add kar dena.', 1, 290],
        ]],
        [$adminId, $userIds[4], [
            ['Rohan: Sir, Kapoor Steel ne advance bhej diya hai.', 1, 420],
            ['Admin: Excellent! Collection entry daal do aaj hi.', 1, 415],
            ['Rohan: Done sir 👍', 1, 410],
        ]],
        [$userIds[1], $userIds[5], [
            ['Kavya: Priya di, Nashik client ka number mil jayega?', 1, 60],
            ['Priya: Bhej rahi hoon, check kar lena.', 0, 55],
        ]],
    ];
    foreach ($conversations as $conv) {
        [$a, $b, $messages] = $conv;
        foreach ($messages as $m) {
            $insertChat->execute([$a, $b, $m[0], $m[1], date('Y-m-d H:i:s', time() - $m[2] * 60)]);
        }
    }
    // Priya -> Admin unread
    $insertChat->execute([$userIds[1], $adminId, 'Sir, weekly report attached kar di hai. Please check.', 0, date('Y-m-d H:i:s', time() - 12 * 60)]);

    // ---------- Edit history (demo entries so admin ko feature turant dikhe) ----------
    try {
        $hasLogs = $pdo->query("SELECT COUNT(*) FROM edit_logs")->fetchColumn();
        if ((int)$hasLogs === 0) {
            $demoClients = $pdo->query("SELECT id, client_name, company_name, status FROM clients ORDER BY id ASC LIMIT 6")->fetchAll();
            $insLog = $pdo->prepare("INSERT INTO edit_logs
                (batch_id, entity_type, entity_id, entity_label, client_id, field_name, old_value, new_value, changed_by, changed_at, ip)
                VALUES (?,?,?,?,?,?,?,?,?,?,?)");
            $demoEdits = [
                [0, 'Status', 'Warm', 'Hot', 1, 3],
                [0, 'Remark', 'Client ne pricing maangi thi.', 'Client ne pricing maangi thi. Proposal bhej diya, kal follow-up.', 0, 3],
                [1, 'Plan', 'Starter Plan · ₹25,000 / year', 'Growth Plan · ₹60,000 / year', 2, 2],
                [1, 'City', 'Surat', 'Ahmedabad', 2, 2],
                [2, 'Status', 'Cold', 'Warm', 3, 5],
                [3, 'Mobile', '9876500001', '9876500111', 0, 6],
                [4, 'Status', 'Cold', 'Prospect', 4, 1],
                [5, 'Remark', 'Demo pending', 'Demo ho gaya, negotiation chal rahi hai.', 0, 4],
            ];
            $seq = 0;
            foreach ($demoEdits as $i => $e) {
                [$cIdx, $field, $oldV, $newV, $byIdx, $daysAgo] = $e;
                $cl = $demoClients[$cIdx] ?? $demoClients[0] ?? null;
                if (!$cl) break;
                $by = (int)($userIds[$byIdx] ?? $adminId);
                $at = date('Y-m-d H:i:s', time() - $daysAgo * 86400 - ($i * 47 * 60));
                $batch = date('YmdHis', strtotime($at)) . '-seed' . sprintf('%04d', $i);
                $insLog->execute([
                    $batch, $field === 'Status' || $field === 'Remark' ? 'remark' : 'client',
                    (int)$cl['id'], $cl['client_name'] . ' · ' . $cl['company_name'], (int)$cl['id'],
                    $field, (string)$oldV, (string)$newV, $by, $at, '127.0.0.1',
                ]);
                $seq++;
            }
        }
    } catch (Throwable $e) { /* history seed optional */ }

    // ---------- v2.0 demo: EOD report, group chat ----------
    try {
        $hasEod = (int)$pdo->query("SELECT COUNT(*) FROM eod_reports")->fetchColumn();
        if ($hasEod === 0) {
            $insEod = $pdo->prepare("INSERT INTO eod_reports (user_id, report_date, clients_new, clients_updated, calls_total, requirement, notes, created_at)
                VALUES (?,?,?,?,?,?,?,?)");
            foreach ([2, 3] as $k => $idx) {
                $insEod->execute([
                    (int)($userIds[$idx] ?? $adminId), date('Y-m-d', strtotime('-1 day')),
                    2 + $k, 4 + $k, 6 + $k,
                    'Aaj 2 naye leads aaye, 3 clients Warm hue. Shah Textiles ka demo kal 11 baje — quote ready karni hai.',
                    'Follow-up pending: Kapoor Steel',
                    now(),
                ]);
            }
        }

        // v2.1 demo: aaj ki status-wise count report (sequence)
        try {
            $hasStatusRep = (int)$pdo->query("SELECT COUNT(*) FROM status_reports")->fetchColumn();
            if ($hasStatusRep === 0) {
                $insRep = $pdo->prepare("INSERT INTO status_reports (user_id, report_date, status, qty, note, created_by, created_at, updated_at)
                    VALUES (?,?,?,?,?,?,?,?)");
                $demoRep = [
                    [0, 'Expected Closing', 2, 'Shah Textiles + Kapoor Steel'],
                    [0, 'Prospect', 2, ''],
                    [0, 'Closed', 1, 'Patel Traders — payment received'],
                    [1, 'Hot', 3, ''],
                    [1, 'Warm', 1, 'Demo done'],
                    [2, 'Prospect', 4, ''],
                ];
                foreach ($demoRep as $d) {
                    $insRep->execute([
                        (int)($userIds[$d[0]] ?? $adminId), today(), $d[1], (int)$d[2], $d[3],
                        (int)($userIds[$d[0]] ?? $adminId), now(), now(),
                    ]);
                }
            }
        } catch (Throwable $e) { error_log('[RP-CRM] status report seed: ' . $e->getMessage()); }

        $hasGroup = (int)$pdo->query("SELECT COUNT(*) FROM chat_groups")->fetchColumn();
        if ($hasGroup === 0) {
            $pdo->prepare("INSERT INTO chat_groups (name, description, created_by, created_at) VALUES (?,?,?,?)")
                ->execute(['Sales Team', 'Daily targets aur follow-ups', $adminId, now()]);
            $gid = (int)$pdo->lastInsertId();
            $insMember = $pdo->prepare("INSERT INTO chat_group_members (group_id, user_id, added_at) VALUES (?,?,?)");
            $memberIds = array_values(array_unique(array_map('intval', array_merge([$adminId], array_slice($userIds, 0, 4)))));
            foreach ($memberIds as $uid) {
                if ($uid <= 0) continue;
                $insMember->execute([$gid, $uid, now()]);
            }
            $insGroupMsg = $pdo->prepare("INSERT INTO chats (sender_id, receiver_id, message, is_read, created_at, group_id) VALUES (?,0,?,1,?,?)");
            $insGroupMsg->execute([$adminId, 'Team, aaj ke 5 hot leads par focus — status update shaam tak bhejein.', date('Y-m-d H:i:s', time() - 200 * 60), $gid]);
            if (isset($userIds[2])) {
                $insGroupMsg->execute([(int)$userIds[2], 'Sir, 2 clients ne demo ka time confirm kar diya hai.', date('Y-m-d H:i:s', time() - 120 * 60), $gid]);
            }
        }
    } catch (Throwable $e) { error_log('[RP-CRM] v2 demo seed: ' . $e->getMessage()); }

    /* ---------------- v2.3: mobile registry backfill (global lock ka base) ---------------- */
    try {
        if ((int)$pdo->query("SELECT COUNT(*) FROM mobile_registry")->fetchColumn() === 0) {
            $rows = $pdo->query("SELECT id, mobile, assigned_user_id FROM clients WHERE mobile <> ''")->fetchAll();
            $ins = $pdo->prepare("INSERT INTO mobile_registry (mobile, client_id, user_id, note, created_at) VALUES (?,?,?,'',?)");
            $ignoreSql = ($GLOBALS['__db_driver'] ?? 'mysql') === 'mysql'
                ? "INSERT IGNORE INTO mobile_registry (mobile, client_id, user_id, note, created_at) VALUES (?,?,?,'',?)"
                : "INSERT OR IGNORE INTO mobile_registry (mobile, client_id, user_id, note, created_at) VALUES (?,?,?,'',?)";
            $ins = $pdo->prepare($ignoreSql);
            foreach ($rows as $r) {
                $m = preg_replace('/\D/', '', (string)$r['mobile']);
                if ($m !== '') $ins->execute([$m, (int)$r['id'], (int)$r['assigned_user_id'], now()]);
            }
        }
    } catch (Throwable $e) { error_log('[RP-CRM] v2.3 registry seed: ' . $e->getMessage()); }

    // Settings marker
    $driver = $GLOBALS['__db_driver'] ?? 'mysql';
    $ignore2 = $driver === 'mysql' ? 'INSERT IGNORE INTO' : 'INSERT OR IGNORE INTO';
    $pdo->prepare("{$ignore2} settings (key_name, value) VALUES ('demo_seeded', '1')")->execute();
}
