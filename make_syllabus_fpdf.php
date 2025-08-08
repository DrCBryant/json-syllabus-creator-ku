<?php
// make_syllabus_fpdf.php — JSON → PDF with FPDF
// Header: KU seal on every page (larger on first)
// Footer: small KU seal + “Page X of Y”
// Debug view: append ?debug=1

$DEBUG = isset($_GET['debug']) && $_GET['debug']=='1';
ini_set('display_errors', $DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// kill stray buffers (prevents phantom first page)
while (ob_get_level() > 0) { ob_end_clean(); }

require __DIR__ . '/fpdf.php';

// ---------- helpers ----------
function fail($msg,$code=400){ http_response_code($code); header('Content-Type:text/plain; charset=UTF-8'); echo $msg; exit; }
function v($a,$path,$def=''){ $cur=$a; foreach(explode('.',$path) as $k){ if(!is_array($cur)||!array_key_exists($k,$cur)) return $def; $cur=$cur[$k]; } return is_scalar($cur)?(string)$cur:$def; }
function enc($s){ return iconv('UTF-8','windows-1252//TRANSLIT',(string)$s); } // FPDF expects CP1252

// simple wrap to a width
function lines($pdf,$x,$y,$w,$text,$fontSize=11,$leading=5){
  $pdf->SetXY($x,$y); $pdf->SetFont('Arial','', $fontSize);
  $words = preg_split('/\s+/u', (string)$text); $line=''; $dy=0;
  foreach($words as $word){
    $test = $line==='' ? $word : $line.' '.$word;
    if($pdf->GetStringWidth(enc($test)) <= $w){ $line=$test; continue; }
    $pdf->Cell($w,5,enc($line),0,1); $pdf->SetX($x); $line=$word; $dy+=$leading;
  }
  if($line!==''){ $pdf->Cell($w,5,enc($line),0,1); $dy+=$leading; }
  return $dy;
}
function bullet_list($pdf,$x,$y,$w,$items,$fontSize=11,$leading=5){
  $dy=0;
  foreach(($items?:[]) as $it){
    $pdf->SetXY($x,$y+$dy); $pdf->SetFont('Arial','', $fontSize);
    $pdf->Cell(4,5, chr(149));
    $pdf->SetXY($x+4,$y+$dy);
    $dy += lines($pdf,$x+4,$y+$dy,$w-4,$it,$fontSize,$leading);
  }
  return $dy;
}

// ---------- PDF subclass with header+footer ----------
class KU_PDF extends FPDF {
  public $logoPath   = 'KUSeal.png';
  public $firstLogoW = 34;   // mm on first page (header)
  public $otherLogoW = 18;   // mm on other pages (header)
  public $topLogoY   = 10;   // mm from top for header logo

  public $footerLogoW = 10;  // mm for footer seal
  public $footerPadY  = 8;   // bottom padding from page edge

  function Header(){
    if (is_file($this->logoPath)) {
      $w = ($this->PageNo()==1) ? $this->firstLogoW : $this->otherLogoW;
      $x = $this->GetPageWidth() - $this->rMargin - $w;
      @$this->Image($this->logoPath, $x, $this->topLogoY, $w);
    }
  }
  function Footer(){
    $this->SetY(-$this->footerPadY - 6); // move up from bottom
    // small seal on the left of the footer area
    if (is_file($this->logoPath)) {
      $y = $this->GetY() - ($this->footerLogoW/4); // slight nudge up
      @$this->Image($this->logoPath, $this->lMargin, $y, $this->footerLogoW);
    }
    // page number centered
    $this->SetFont('Arial','',9);
    $this->SetTextColor(60,60,60);
    $this->Cell(0,6, enc('Page '.$this->PageNo().' of {nb}'), 0, 0, 'C');
  }
}

// ---------- UI ----------
if($_SERVER['REQUEST_METHOD']==='GET'){
  echo '<!doctype html><meta charset="utf-8"><title>Syllabus PDF</title>
  <style>body{font:14px system-ui,Segoe UI,Roboto,Arial;margin:2rem auto;max-width:720px}
  .card{border:1px solid #ddd;padding:1rem;border-radius:8px}</style>
  <h1>Syllabus PDF (FPDF + KU header & footer)</h1>
  <p>Ensure <code>fpdf.php</code> and <code>KUSeal.png</code> sit next to this file. Append <code>?debug=1</code> for error details.</p>
  <div class=card>
    <form method=post enctype=multipart/form-data>
      <label>JSON file <input type=file name=json accept=".json,application/json" required></label>
      <button type=submit>Build PDF</button>
    </form>
  </div>'; exit;
}

// ---------- process ----------
if(!isset($_FILES['json']) || $_FILES['json']['error']!==UPLOAD_ERR_OK) fail('Upload failed.');
$raw  = file_get_contents($_FILES['json']['tmp_name']);
$data = json_decode($raw,true);
if(!is_array($data)) fail('Malformed JSON.');

$code  = v($data,'course_info.code','COURSE');
$title = v($data,'course_info.title','Course Title');

// build
$pdf = new KU_PDF('P','mm','Letter');
$pdf->AliasNbPages();                 // enables {nb} in footer
$pdf->SetMargins(15,15,15);
$pdf->SetAutoPageBreak(true, 20);     // a little extra for footer
$pdf->AddPage();

// Header block (text)
$pdf->SetFont('Arial','B',16);
$pdf->Cell(0,8, enc($code.': '.$title.' Syllabus'), 0, 1, 'L');
$pdf->SetFont('Arial','',9);
$pdf->Cell(0,5, enc('Curriculum & Instruction • 4030 Wake Forest Rd, Suite 349, Raleigh, NC 27609'), 0, 1, 'L');
$pdf->Cell(0,5, enc('president@kerygmauniversity.org • kerygmauniversity.org'), 0, 1, 'L');
$pdf->Ln(2); $pdf->SetDrawColor(0,0,0);
$pdf->Line(15, $pdf->GetY(), 215-15, $pdf->GetY()); $pdf->Ln(4);

// Course Overview
$pdf->SetFont('Arial','B',12); $pdf->Cell(0,6, enc('Course Overview'),0,1);
$pdf->SetFont('Arial','',11);
$colW = (215-30)/2; $yStart = $pdf->GetY();
$leftY=$yStart; $rightY=$yStart; $leftX=15; $rightX=15+$colW+6; $blockW=$colW;

$leftY  += lines($pdf,$leftX,$leftY,$blockW,"Course: $code — $title");
$leftY  += lines($pdf,$leftX,$leftY,$blockW,"Instructor: ".v($data,'instructor.name').', '.v($data,'instructor.degree'));
$leftY  += lines($pdf,$leftX,$leftY,$blockW,"Email: ".v($data,'instructor.email'));
$rightY += lines($pdf,$rightX,$rightY,$blockW,"Method of Instruction: ".v($data,'instruction_method'));
$rightY += lines($pdf,$rightX,$rightY,$blockW,"LMS: ".v($data,'course_link'));
$pdf->Ln(max($leftY,$rightY)-$yStart + 2);

// Description
$pdf->SetFont('Arial','B',12); $pdf->Cell(0,6, enc('Course Description'),0,1);
$pdf->SetFont('Arial','',11);
$pdf->MultiCell(0,5, enc(v($data,'course_description')) ); $pdf->Ln(1);

// Outcomes
$pdf->SetFont('Arial','B',12); $pdf->Cell(0,6, enc('What you will learn in this course'),0,1);
$pdf->SetFont('Arial','',11);
bullet_list($pdf,20,$pdf->GetY(),215-40,$data['learning_outcomes'] ?? []); $pdf->Ln(1);

// Materials
$pdf->SetFont('Arial','B',12); $pdf->Cell(0,6, enc('COURSE MATERIALS'),0,1);
$pdf->SetFont('Arial','B',11); $pdf->Cell(0,6, enc('Required Technology'),0,1);
$pdf->SetFont('Arial','',11);
bullet_list($pdf,20,$pdf->GetY(),215-40,[
  'Internet-connected device (recommended: laptop)',
  'Reliable internet connection',
  'Word processor (Microsoft Word, OpenOffice, or Google Docs recommended)'
]);
$pdf->Ln(1);
$pdf->SetFont('Arial','B',11); $pdf->Cell(0,6, enc('Required Reading, Video, or Lab Materials'),0,1);
$pdf->SetFont('Arial','',11);
bullet_list($pdf,20,$pdf->GetY(),215-40,$data['course_materials']['required_texts'] ?? []);
$pdf->SetFont('Arial','I',9);
$pdf->MultiCell(0,4, enc(
  "Additional required videos, articles, and lab materials will be provided via the LMS. ".
  "If you need a textbook, email president@kerygmauniversity.org (subject: Textbook Hardship). ".
  "Kairos students: admissions@kerygmauniversity.org for Digital Theological Library access."
));
$pdf->Ln(1);
$pdf->SetFont('Arial','B',11); $pdf->Cell(0,6, enc('Recommended (Optional) Texts or Other Materials'),0,1);
$pdf->SetFont('Arial','',11);
$recs = $data['course_materials']['recommended_texts'] ?? [];
$recs[] = 'Any other resources suggested by the instructor during the term.';
bullet_list($pdf,20,$pdf->GetY(),215-40,$recs); $pdf->Ln(2);

// Notices
$pdf->SetFont('Arial','B',12); $pdf->Cell(0,6, enc('Content Notices and Trigger Warnings'),0,1);
$pdf->SetFont('Arial','',11);
$pdf->MultiCell(0,5, enc(v($data,'notices.content_trigger')));

// Schedule
$pdf->AddPage();
$pdf->SetFont('Arial','B',12); $pdf->Cell(0,6, enc('Course Schedule'),0,1);
$pdf->SetFont('Arial','',11);
foreach(($data['course_schedule'] ?? []) as $w){
  $pdf->SetFont('Arial','B',11);
  $pdf->Cell(0,6, enc('Week '.(string)($w['week'] ?? '').': '.(string)($w['title'] ?? '')), 0, 1);
  $pdf->SetFont('Arial','I',11);
  if(!empty($w['readings'])){ $pdf->Cell(0,5, enc('Required Readings:'),0,1); $pdf->SetFont('Arial','',11); bullet_list($pdf,22,$pdf->GetY(),215-44,$w['readings']); $pdf->Ln(1); }
  if(!empty($w['videos']))  { $pdf->SetFont('Arial','I',11); $pdf->Cell(0,5, enc('Required Videos:'),0,1); $pdf->SetFont('Arial','',11); bullet_list($pdf,22,$pdf->GetY(),215-44,$w['videos']);   $pdf->Ln(1); }
  if(!empty($w['reflection_questions'])){
    $pdf->SetFont('Arial','I',11); $pdf->Cell(0,5, enc('Reflection Questions:'),0,1);
    $pdf->SetFont('Arial','',11); bullet_list($pdf,22,$pdf->GetY(),215-44,$w['reflection_questions']); $pdf->Ln(2);
  }
  if($pdf->GetY() > 250){ $pdf->AddPage(); }
}

// Assessment & Grading
$pdf->AddPage();
$pdf->SetFont('Arial','B',12); $pdf->Cell(0,6, enc('Method of Assessment & Grading Scale'),0,1);
$pdf->SetFont('Arial','',10);
$scale = [
 ['A+','Excellent','98–100','4.0','980–1000'], ['A','Excellent','94–97','3.7','940–979'],
 ['A-','Excellent','90–93','3.5','900–939'],   ['B+','Good','88–89','3.3','880–899'],
 ['B','Good','84–87','3.1','840–879'],         ['B-','Good','80–83','2.9','800–839'],
 ['C+','Average','78–79','2.7','780–799'],     ['C','Average','74–77','2.5','740–779'],
 ['C-','Average','70–73','2.3','700–739'],     ['D+','Passing','68–69','2.1','680–699'],
 ['D','Passing','64–67','1.9','640–679'],      ['D-','Passing','60–63','1.7','600–639'],
 ['F','Failure','59 or below','0.0','0–599'],
];
$pdf->SetFillColor(244,244,244); $pdf->SetDrawColor(200,200,200);
$pdf->SetFont('Arial','B',10);
$pdf->Cell(18,6,enc('Grade'),1,0,'L',true);
$pdf->Cell(28,6,enc('Standard'),1,0,'L',true);
$pdf->Cell(28,6,enc('Scale'),1,0,'L',true);
$pdf->Cell(28,6,enc('Quality Pts'),1,0,'L',true);
$pdf->Cell(40,6,enc('1000-Point Scale'),1,1,'L',true);
$pdf->SetFont('Arial','',10);
foreach($scale as $row){
  $pdf->Cell(18,6,enc($row[0]),1,0);
  $pdf->Cell(28,6,enc($row[1]),1,0);
  $pdf->Cell(28,6,enc($row[2]),1,0);
  $pdf->Cell(28,6,enc($row[3]),1,0);
  $pdf->Cell(40,6,enc($row[4]),1,1);
}
$pdf->Ln(3);
$pdf->SetFont('Arial','B',11); $pdf->Cell(0,6, enc('Course Evaluation will be based on:'),0,1);
$pdf->SetFont('Arial','B',10); $pdf->SetFillColor(244,244,244);
$pdf->Cell(70,6,enc('Evaluation Type'),1,0,'L',true);
$pdf->Cell(20,6,enc('#'),1,0,'L',true);
$pdf->Cell(40,6,enc('Max Points Per'),1,0,'L',true);
$pdf->Cell(30,6,enc('Total Points'),1,1,'L',true);
$pdf->SetFont('Arial','',10); $sum=0;
foreach(($data['assessment_method'] ?? []) as $r){
  $tp=(int)($r['total_points'] ?? 0); $sum += $tp;
  $pdf->Cell(70,6,enc((string)($r['type'] ?? '')),1,0);
  $pdf->Cell(20,6,enc((string)($r['count'] ?? '')),1,0);
  $pdf->Cell(40,6,enc((string)($r['points_per_item'] ?? '')),1,0);
  $pdf->Cell(30,6,enc((string)$tp),1,1);
}
$pdf->SetFont('Arial','B',10);
$pdf->Cell(130,6,enc('Total Points'),1,0,'R',true);
$pdf->Cell(30,6,enc((string)$sum),1,1,'L',true);

// finalize
while (ob_get_level()>0) { ob_end_clean(); }
$fn = preg_replace('/[^A-Za-z0-9_\-]+/','_', $code.'_'.$title.'_Syllabus').'.pdf';
$pdf->Output('I', $fn);
exit;