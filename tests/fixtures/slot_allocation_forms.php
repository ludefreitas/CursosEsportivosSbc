<?php
if(PHP_SAPI!=='cli')exit;
define('ROOT_PATH',dirname(__DIR__,2));require ROOT_PATH.'/app/Helpers/functions.php';
foreach(['class','weekly','special-create','special-edit'] as $type){ ?>
<form id="<?php echo e($type); ?>" <?php if($type==='class'){ ?>data-course-form="class"<?php } ?> class="stack-form">
<input name="id" type="hidden" value="">
<?php $slotIdPrefix='';require ROOT_PATH.'/app/Views/admin/partials/special_schedule_slot_fields.php'; ?>
<?php foreach(['geral','pcd','plm','pvs'] as $category){ ?><input type="number" min="0" name="vagas_espera_<?php echo e($category); ?>" value="0"><?php } ?>
<button type="submit">Salvar</button>
</form>
<?php }
