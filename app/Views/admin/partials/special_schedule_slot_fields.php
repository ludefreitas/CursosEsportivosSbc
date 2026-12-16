<?php $slotIdPrefix = (string) ($slotIdPrefix ?? ''); ?>
<label class="checkbox-chip"><input type="checkbox" name="sem_vagas_gerais" value="1"><span>Este horário não terá vagas para público geral</span></label>
<label data-class-general-slots><span>Vagas totais</span><input type="number" name="vagas_totais" min="0" max="2147483647" step="1" required></label>
<div class="grid-four">
<?php foreach (['geral'=>'gerais','pcd'=>'PCD','plm'=>'PLM','pvs'=>'PVS'] as $category=>$label) { ?>
    <label <?php echo $category==='geral'?'data-class-general-slots':''; ?>><span>Vagas <?php echo e($label); ?></span><input type="number" name="vagas_<?php echo e($category); ?>" <?php if($slotIdPrefix!==''){ ?>id="<?php echo e($slotIdPrefix.$category); ?>"<?php } ?> min="0" max="2147483647" step="1" required></label>
<?php } ?>
</div>
