<?php
namespace App\Services;
use App\Core\Database;
use PDO;
use RuntimeException;
class ClassCertificateRuleService
{
    public function listClasses(?int $professorId = null): array
    {
        $sql='SELECT t.*, te.nome AS temporada_nome, te.data_inicio AS temporada_inicio, cm.aulas_inicio,
            m.nome AS modalidade_nome, m.tipo_ambiente, COALESCE(NULLIF(l.apelido_local,\'\'),l.nome_local) AS local_nome,
            e.nome AS espaco_nome, p.nome_completo AS professor_principal_nome
            FROM turmas t JOIN temporadas te ON te.id=t.temporada_id
            JOIN modalidades m ON m.id=t.modalidade_id JOIN locais_treino l ON l.id=t.local_treino_id
            JOIN espacos_treino e ON e.id=t.espaco_treino_id
            LEFT JOIN cronogramas_modalidade cm ON cm.id=t.cronograma_modalidade_id
            LEFT JOIN contas c ON c.id=t.professor_conta_id LEFT JOIN pessoas p ON p.cpf=c.cpf';
        $params=[];
        if ($professorId!==null) {
            $sql.=' WHERE (t.professor_conta_id=:principal OR EXISTS(SELECT 1 FROM turmas_professores tp WHERE tp.turma_id=t.id AND tp.professor_conta_id=:auxiliar))';
            $params=[':principal'=>$professorId,':auxiliar'=>$professorId];
        }
        $stmt=Database::connection()->prepare($sql.' ORDER BY te.data_inicio DESC, t.nome, t.id');$stmt->execute($params);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        $days=[1=>'Segunda-feira',2=>'Terça-feira',3=>'Quarta-feira',4=>'Quinta-feira',5=>'Sexta-feira',6=>'Sábado',7=>'Domingo'];
        foreach($rows as &$row){
            $selected=explode(',', (string)($row['dias_semana']??''));$names=[];
            foreach(is_array($selected)?$selected:[] as $day)if(isset($days[(int)$day]))$names[]=$days[(int)$day];
            $row['dias_semana_descricao']=implode(' e ',$names);
            $date=trim((string)($row['aulas_inicio']??$row['temporada_inicio']??''));
            try{$reference=new \DateTimeImmutable($date!==''?$date:'today');}catch(\Throwable $e){$reference=new \DateTimeImmutable('today');}
            $row['faixa_etaria_descricao']=describe_age_rule((int)$row['idade_minima'],(int)$row['idade_maxima'],(string)$row['criterio_faixa_etaria'],$reference)['detailed'];
        }unset($row);
        return $rows;
    }
    public function change(int $classId,string $type,string $rule,string $previous,int $actorId,bool $admin): array
    {
        if($classId<1||!in_array($type,['clinico','dermatologico'],true)||!in_array($rule,['exigir','dispensar'],true)||!in_array($previous,['global','exigir','dispensar'],true))throw new RuntimeException('Informe uma turma, um tipo de atestado e uma regra válidos.');
        $column='regra_atestado_'.$type;$pdo=Database::connection();$pdo->beginTransaction();
        try{
            $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'':' FOR UPDATE';
            $stmt=$pdo->prepare('SELECT id,professor_conta_id,regra_atestado_clinico,regra_atestado_dermatologico FROM turmas WHERE id=:id'.$lock);$stmt->execute([':id'=>$classId]);$class=$stmt->fetch(PDO::FETCH_ASSOC);
            if(!$class)throw new RuntimeException('Turma não encontrada.');
            if(!$admin&&(int)$class['professor_conta_id']!==$actorId){
                $assigned=$pdo->prepare('SELECT 1 FROM turmas_professores WHERE turma_id=:turma AND professor_conta_id=:professor');$assigned->execute([':turma'=>$classId,':professor'=>$actorId]);
                if(!$assigned->fetchColumn())throw new RuntimeException('Você não possui acesso para alterar esta turma.');
            }
            $current=(string)($class[$column]??'global');
            if($current!==$previous&&$current!==$rule)throw new RuntimeException('A regra foi alterada por outro usuário. Consulte novamente a lista.');
            if($current!==$rule){
                $stmt=$pdo->prepare('UPDATE turmas SET '.$column.'=:regra WHERE id=:id');$stmt->execute([':regra'=>$rule,':id'=>$classId]);
                AuditLogService::record('turma_regra_atestado_alterada','turma',$classId,['tipo_atestado'=>$type,'regra_anterior'=>$current,'regra_nova'=>$rule,'conta_id'=>$actorId]);
            }
            $class[$column]=$rule;$pdo->commit();return ['regra_atestado_clinico'=>$class['regra_atestado_clinico'],'regra_atestado_dermatologico'=>$class['regra_atestado_dermatologico']];
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
}
