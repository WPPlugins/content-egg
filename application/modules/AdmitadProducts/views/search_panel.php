<div class="col-sm-3">        
    <input class="form-control input-sm" ng-model="query_params.<?php echo $module_id; ?>.price_from" ng-init="query_params.<?php echo $module_id; ?>.price_from = ''" placeholder="<?php _e('Min. price', 'content-egg');?>" />
</div>
<div class="col-sm-3">        
    <input class="form-control input-sm" ng-model="query_params.<?php echo $module_id; ?>.price_to" ng-init="query_params.<?php echo $module_id; ?>.price_to = ''" placeholder="<?php _e('Max. price', 'content-egg');?>" />
</div>
