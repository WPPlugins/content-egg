<div class="search_results" ng-show="models.<?php echo $module_id; ?>.results.length > 0 && !models.<?php echo $module_id; ?>.processing">
    <div class="row search_results_row" ng-class="{'result_added' : result.added}" ng-click="add(result, '<?php echo $module_id; ?>')" repeat-done ng-repeat="result in models.<?php echo $module_id; ?>.results">
        <div class="col-md-1">
            <img ng-src="{{result.img}}" ng-if="result.img" class="img-thumbnail" />
        </div>
        <div class="col-md-11">
            <strong ng-show="result.title">{{result.title}}</strong>
            <p ng-show="result.description">{{result.description | limitTo: 200}}{{result.description.length > 200 ? '&hellip;' : ''}}</p>
            <p ng-show="result.price">{{result.currencyCode}} <strike ng-show="result.priceOld">{{result.priceOld}}</strike> {{result.price}}</p>
        </div>
    </div>
</div>