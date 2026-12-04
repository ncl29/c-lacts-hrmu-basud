<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employees', 'gender')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('gender', 20)->nullable()->after('last_name');
            });
        }

        $femaleNames = [
            'maria', 'ma', 'mary', 'vicky', 'victoria', 'marjory', 'marjorie', 'ana', 'anna',
            'anne', 'ann', 'anne-marie', 'annabelle', 'angel', 'angela', 'angelica', 'angeline',
            'bea', 'bianca', 'camille', 'carla', 'carmen', 'carolina', 'catherine', 'cecilia',
            'charlotte', 'cherry', 'cheryl', 'christine', 'claire', 'clarisse', 'cristina',
            'cynthia', 'daisy', 'danica', 'daniela', 'diana', 'diane', 'elena', 'elizabeth',
            'ella', 'ellen', 'emily', 'emma', 'erica', 'erika', 'esther', 'eva', 'evelyn',
            'faith', 'fatima', 'faye', 'florence', 'frances', 'gemma', 'genevieve', 'geraldine',
            'gloria', 'grace', 'hannah', 'hazel', 'helen', 'irene', 'isabel', 'isabella',
            'iva', 'ivy', 'jackie', 'jacqueline', 'jane', 'janet', 'janice', 'jasmine', 'jean',
            'jenny', 'jennifer', 'jessica', 'jillian', 'joan', 'joanna', 'jocelyn', 'josie',
            'joy', 'joyce', 'judith', 'judy', 'julia', 'julie', 'karen', 'karla', 'kate',
            'katherine', 'kathleen', 'katrina', 'kay', 'kaye', 'kimberly', 'kristel', 'kristine',
            'lara', 'laura', 'lea', 'leah', 'lena', 'lilian', 'lillian', 'linda', 'lisa',
            'liza', 'lorena', 'lorna', 'louise', 'lourdes', 'lucia', 'lucy', 'luz', 'lydia',
            'lynn', 'mae', 'magdalena', 'marian', 'maricel', 'maricris', 'marie', 'marilyn',
            'marissa', 'marites', 'marlene', 'martha', 'may', 'melanie', 'melissa', 'mercedita',
            'michelle', 'mikyla', 'mikylla', 'milagros', 'mira', 'miriam', 'monica', 'myrna', 'nadine',
            'nancy', 'natalie', 'nellie', 'nena', 'nica', 'nicole', 'nina', 'noemi', 'nora',
            'divine', 'shaliemar',
            'norma', 'olivia', 'pamela', 'patricia', 'paula', 'pauline', 'pearl', 'pia',
            'priscilla', 'queen', 'rachel', 'raquel', 'rebecca', 'regina', 'remy', 'reyna',
            'ria', 'rica', 'rita', 'rochelle', 'romina', 'rosa', 'rosalie', 'rosario', 'rose',
            'roselyn', 'rosemarie', 'rowena', 'ruby', 'ruth', 'salome', 'samantha', 'sandra',
            'sarah', 'sharon', 'sheila', 'sheryl', 'shirley', 'sofia', 'sophia', 'stephanie',
            'susan', 'suzanne', 'sylvia', 'teresa', 'teresita', 'theresa', 'tina', 'tricia',
            'trisha', 'vanessa', 'veronica', 'vilma', 'virginia', 'vivian', 'wendy', 'wilma',
            'yolanda', 'yvonne', 'zoe',
        ];

        $maleNames = [
            'aaron', 'abraham', 'adam', 'adrian', 'al', 'alan', 'albert', 'alberto', 'aldo',
            'alejandro', 'alex', 'alexander', 'alfonso', 'alfred', 'alfredo', 'allan', 'allen',
            'alvin', 'amado', 'andre', 'andres', 'andrew', 'andy', 'angelo', 'anthony', 'antonio',
            'archie', 'ariel', 'armand', 'armando', 'arnel', 'arnold', 'arturo', 'august',
            'ben', 'benjamin', 'benjie', 'bernard', 'bernardo', 'billy', 'bob', 'bobby',
            'brandon', 'brian', 'bruno', 'bryan', 'carl', 'carlo', 'carlos', 'carmelo', 'cesar',
            'charles', 'charlie', 'chris', 'christian', 'christopher', 'clarence', 'clark',
            'claudio', 'clemente', 'clifford', 'clyde', 'craton', 'cris', 'cristian', 'cristopher',
            'cyrus', 'dan', 'daniel', 'danilo', 'dante', 'dario', 'darwin', 'dave', 'david',
            'dean', 'dennis', 'derek', 'dexter', 'diego', 'dionisio', 'domingo', 'dominic',
            'don', 'donald', 'ed', 'eddie', 'edgar', 'edgardo', 'edmund', 'eduardo', 'edward',
            'edwin', 'efren', 'elias', 'elmer', 'elpidio', 'elvis', 'emil', 'emilio', 'emmanuel',
            'enrico', 'enrique', 'eric', 'erick', 'ernest', 'ernesto', 'erwin', 'esteban',
            'eugene', 'eulogio', 'felix', 'ferdinand', 'fernando', 'fidel', 'florentino',
            'francis', 'francisco', 'frank', 'franklin', 'fred', 'freddie', 'frederick',
            'gabriel', 'gary', 'gene', 'george', 'gerald', 'gerard', 'gerardo', 'gil', 'gilbert',
            'gino', 'glenn', 'godofredo', 'greg', 'gregorio', 'guillermo', 'harold', 'harry',
            'hector', 'henry', 'herbert', 'herman', 'hernando', 'homer', 'horacio', 'howard',
            'hugo', 'ian', 'ignacio', 'irving', 'isaac', 'ismael', 'israel', 'ivan', 'jack',
            'jacob', 'jaime', 'james', 'jansen', 'jared', 'jason', 'jasper', 'javier', 'jay',
            'jayson', 'jeff', 'jeffrey', 'jeremiah', 'jeremy', 'jerome', 'jerry', 'jesse',
            'jesus', 'jethro', 'jim', 'jimmy', 'joel', 'joey', 'johann', 'john', 'johnny', 'jon',
            'jonas', 'jonathan', 'jordan', 'jorge', 'jose', 'joseph', 'joshua', 'joselito',
            'jovan', 'juan', 'juanito', 'jude', 'julian', 'julio', 'julius', 'jun', 'junior',
            'justin', 'karl', 'keith', 'ken', 'kenneth', 'kevin', 'kirk', 'kyle', 'lance',
            'larry', 'laurence', 'lawrence', 'leandro', 'leo', 'leon', 'leonard', 'leonardo',
            'leopoldo', 'lester', 'levi', 'liam', 'lito', 'lloyd', 'lorenzo', 'louie', 'louis',
            'lucas', 'luis', 'luke', 'manuel', 'marc', 'marcelo', 'marco', 'marcos', 'marcus',
            'mario', 'mark', 'marlon', 'martin', 'marvin', 'mateo', 'matthew', 'maurice',
            'max', 'melvin', 'michael', 'miguel', 'mike', 'miko', 'moises', 'nathan',
            'nathaniel', 'neil', 'nelson', 'nestor', 'nicholas', 'nick', 'nico', 'nicolas',
            'noel', 'nolan', 'norbert', 'norman', 'oliver', 'omar', 'orlando', 'oscar',
            'pablo', 'patrick', 'paul', 'paulo', 'pedro', 'peter', 'philip', 'phillip',
            'rafael', 'ralph', 'ramon', 'randy', 'raul', 'ray', 'raymond', 'raymund',
            'reynaldo', 'ricardo', 'richard', 'rick', 'ricky', 'roberto', 'robin', 'rodolfo',
            'rodrigo', 'roel', 'roger', 'rolando', 'roman', 'romeo', 'ron', 'ronald',
            'ronaldo', 'ronnie', 'roy', 'ruben', 'rudy', 'russell', 'ryan', 'salvador',
            'sam', 'samuel', 'santiago', 'scott', 'sean', 'sebastian', 'sergio', 'seth',
            'shunn', 'simon', 'solomon', 'stanley', 'stephen', 'steve', 'steven', 'teodoro',
            'thomas', 'timothy', 'tito', 'tobias', 'tom', 'tomas', 'tony', 'trevor', 'troy',
            'ulysses', 'vicente', 'victor', 'vincent', 'virgilio', 'walter', 'warren', 'wayne',
            'wilfredo', 'william', 'willie', 'wilson', 'winston', 'xavier', 'zack',
        ];

        $employees = DB::table('employees')->whereNull('gender')->orWhere('gender', '')->get();

        foreach ($employees as $emp) {
            // 1. Infer from existing gender-specific leave applications if any
            $hasFemaleLeave = DB::table('leave_applications as la')
                ->join('leave_types as lt', 'la.leave_type_id', '=', 'lt.leave_type_id')
                ->where('la.employee_id', $emp->employee_id)
                ->whereIn('lt.code', ['ML', 'SLBW', 'VAWC'])
                ->exists();
            if ($hasFemaleLeave) {
                DB::table('employees')->where('employee_id', $emp->employee_id)->update(['gender' => 'Female']);
                continue;
            }

            $hasMaleLeave = DB::table('leave_applications as la')
                ->join('leave_types as lt', 'la.leave_type_id', '=', 'lt.leave_type_id')
                ->where('la.employee_id', $emp->employee_id)
                ->where('lt.code', 'PL')
                ->exists();
            if ($hasMaleLeave) {
                DB::table('employees')->where('employee_id', $emp->employee_id)->update(['gender' => 'Male']);
                continue;
            }

            // 2. Infer from first name tokens
            $firstSource = trim((string) ($emp->first_name ?? ''));
            if ($firstSource === '') {
                $full = trim((string) ($emp->full_name ?? ''));
                if (str_contains($full, ',')) {
                    $parts = explode(',', $full, 2);
                    $firstSource = trim($parts[1] ?? '');
                } else {
                    $firstSource = $full;
                }
            }

            $tokens = preg_split('/[\s.]+/', strtolower($firstSource)) ?: [];
            $matchedGender = null;
            foreach ($tokens as $tok) {
                if ($tok === '') continue;
                if (in_array($tok, $femaleNames, true)) {
                    $matchedGender = 'Female';
                    break;
                }
                if (in_array($tok, $maleNames, true)) {
                    $matchedGender = 'Male';
                    break;
                }
            }

            if ($matchedGender !== null) {
                DB::table('employees')->where('employee_id', $emp->employee_id)->update(['gender' => $matchedGender]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive backfill
    }
};
