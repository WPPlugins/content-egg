<?php

use ContentEgg\application\components\ModuleManager;
?>
<table cellspacing="2" cellpadding="5" style="width: 100%;" class="form-table">
    <tbody>

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="name"><?php _e('Название', 'content-egg'); ?></label>
            </th>
            <td>
                <input id="name" name="item[name]" type="text" value="<?php echo esc_attr($item['name']) ?>"
                       size="50" class="code" placeholder="<?php _e('Название для автоблоггинга (необязательно)', 'content-egg'); ?>">
            </td>
        </tr>

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="status"><?php _e('Статус задания', 'content-egg'); ?></label>
            </th>
            <td>
                <select id="status" name="item[status]">
                    <option value="1"<?php if ($item['status']) echo ' selected="selected"'; ?>><?php _e('Работает', 'content-egg'); ?></option>
                    <option value="0"<?php if (!$item['status']) echo ' selected="selected"'; ?>><?php _e('Остановлен', 'content-egg'); ?></option>
                </select>
                <p class="description"><?php _e('Aвтоблоггинг можно приостановить.', 'content-egg'); ?></p>                                
            </td>
        </tr>        

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="run_frequency"><?php _e('Периодичность запуска', 'content-egg'); ?></label>
            </th>
            <td>
                <select id="run_frequency" name="item[run_frequency]">
                    <option value="43200"<?php if ($item['run_frequency'] == 43200) echo ' selected="selected"'; ?>><?php _e('Два раза в сутки', 'content-egg'); ?></option>
                    <option value="86400"<?php if ($item['run_frequency'] == 86400) echo ' selected="selected"'; ?>><?php _e('Один раз в сутки', 'content-egg'); ?></option>
                    <option value="259200"<?php if ($item['run_frequency'] == 259200) echo ' selected="selected"'; ?>><?php _e('Каждые три дня', 'content-egg'); ?></option>
                    <option value="604800"<?php if ($item['run_frequency'] == 604800) echo ' selected="selected"'; ?>><?php _e('Один раз в неделю', 'content-egg'); ?></option>
                </select>  
                <p class="description"><?php _e('Как часто запускать это задание автоблоггинга.', 'content-egg'); ?></p>                
            </td>
        </tr> 

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="keywords"><?php _e('Ключевые слова', 'content-egg'); ?></label>
            </th>
            <td>
                <textarea rows="10" id="keywords" name="item[keywords]" class="small-text"><?php echo esc_html($item['keywords']) ?></textarea>
                <p class="description">
                    <?php _e('Каждое слово - с новой строки.', 'content-egg'); ?>
                    <?php _e('Одно ключевое слово - это один пост.', 'content-egg'); ?>
                    <?php _e('Обработанные слова отмечены [квадратными скобками].', 'content-egg'); ?>
                    <?php _e('Когда обработка всех слов закончится, задание будет остановлено.', 'content-egg'); ?>
                </p>
            </td>
        </tr>        

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="keywords_per_run"><?php _e('Обрабатывать ключевых слов', 'content-egg'); ?></label>
            </th>
            <td>
                <input id="keywords_per_run" name="item[keywords_per_run]" value="<?php echo esc_attr($item['keywords_per_run']) ?>"
                       type="number" class="small-text">
                <p class="description"><?php _e('Сколько ключевых слов обрабатывать за однин раз. Не рекомендуется устанавливать это значение более 5, чтобы излишне не нагружать сервер.', 'content-egg'); ?></p>
            </td>
        </tr>

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="include_modules"><?php _e('Только выбранные модули', 'content-egg'); ?></label>
            </th>
            <td>                
                <div class="cegg-checkboxgroup">
                    <?php foreach (ModuleManager::getInstance()->getParserModules(false) as $module): ?>
                        <div class="cegg-checkbox">
                            <label><input <?php if(in_array($module->getId(), $item['include_modules'])) echo 'checked'; ?> value="<?php echo esc_attr($module->getId()); ?>" type="checkbox" name="item[include_modules][]" /><?php echo $module->getName(); ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="description">
                    <?php _e('Запускать только выбранные модули для этого задания.', 'content-egg'); ?>
                    <?php _e('Если ничего не выбрано, то подразумевается все активные модули на момент запуска автоблоггинга.', 'content-egg'); ?>
                </p>                
            </td>
        </tr>

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="exclude_modules"><?php _e('Исключить модули', 'content-egg'); ?></label>
            </th>
            <td>                
                <div class="cegg-checkboxgroup">
                    <?php foreach (ModuleManager::getInstance()->getParserModules(false) as $module): ?>
                        <div class="cegg-checkbox">
                            <label><input <?php if(in_array($module->getId(), $item['exclude_modules'])) echo 'checked'; ?> value="<?php echo esc_attr($module->getId()); ?>" type="checkbox" name="item[exclude_modules][]" /><?php echo $module->getName(); ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="description">
                    <?php _e('Выбранные модули в этой конфигурации не будут запускаться.', 'content-egg'); ?>
                </p>                
            </td>
        </tr>        
        
        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="template_title"><?php _e('Шаблон заголовка', 'content-egg'); ?></label>
            </th>
            <td>

                <input id="template_title" name="item[template_title]" value="<?php echo esc_attr($item['template_title']) ?>"
                       type="text" class="regular-text ltr">
                <p class="description">
                    <?php _e('Шаблон для заголовка поста.', 'content-egg'); ?>
                    <?php _e('Используйте теги:', 'content-egg'); ?> %KEYWORD%.<br>
                    <?php _e('Для обображения данных плагина используйте специальные теги, например:', 'content-egg'); ?> %Amazon.title%.<br>
                    <?php _e('Вы также можете задать порядковый индекс для доступа к данным плагина:', 'content-egg'); ?> %Amazon.0.price%.<br>
                    <?php _e('Вы можете использовать "формулы" с перечислением синонимов, из которых будет выбран один случайный вариант, например, {Скидка|Распродажа|Дешево}.', 'content-egg'); ?>
                </p>                
            </td>
        </tr>          

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="template_body"><?php _e('Шаблон поста', 'content-egg'); ?></label>
            </th>
            <td>

                <textarea rows="4" id="template_body" name="item[template_body]"><?php echo esc_html($item['template_body']) ?></textarea>
                <p class="description">
                    <?php _e('Шаблон тела поста.', 'content-egg'); ?><br>
                    <?php _e('Вы можете использовать шорткоды, точно также, как вы делаете это в обычных постах, например: ', 'content-egg'); ?>                    
                    [content-egg module=Amazon template=grid]<br>
                    <?php _e('"Форумлы", а также все теги из шаблона заголовка, также будут работать и здесь.', 'content-egg'); ?><br>
                    
                </p>                
            </td>
        </tr>         

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="post_status"><?php _e('Статус поста', 'content-egg'); ?></label>
            </th>
            <td>
                <select id="post_status" name="item[post_status]">
                    <option value="1"<?php if ($item['post_status'] == 1) echo ' selected="selected"'; ?>>Publish</option>                    
                    <option value="0"<?php if ($item['post_status'] == 0) echo ' selected="selected"'; ?>>Pending</option>
                </select>                
            </td>
        </tr>         

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="user_id"><?php _e('Пользователь', 'content-egg'); ?></label>
            </th>
            <td>
                <?php
                wp_dropdown_users(array('name' => 'item[user_id]',
                    'who' => 'authors', 'id' => 'user_id', 'selected' => $item['user_id']));
                ?>
                <p class="description"><?php _e('От имени этого пользователя будут публиковаться посты.', 'content-egg'); ?></p>                
            </td>
        </tr> 

        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="category"><?php _e('Категория', 'content-egg'); ?></label>
            </th>
            <td>
                <?php
                wp_dropdown_categories(array('name' => 'item[category]',
                    'id' => 'category', 'selected' => $item['category'], 'hide_empty' => false));
                ?>
                <p class="description"><?php _e('Категория для постов.', 'content-egg'); ?></p>                
            </td>
        </tr>      

        
        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="min_modules_count"><?php _e('Требуется минимум модулей', 'content-egg'); ?></label>
            </th>
            <td>
                <input id="min_modules_count" name="item[min_modules_count]" value="<?php echo esc_attr($item['min_modules_count']) ?>"
                       type="number" class="small-text">
                <p class="description"><?php _e('Пост не будет опубликован, если контент не найден для этого количества модулей. ', 'content-egg'); ?></p>                
            </td>
        </tr>        
        
        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="required_modules"><?php _e('Обязательные модули', 'content-egg'); ?></label>
            </th>
            <td>                
                <div class="cegg-checkboxgroup">
                    <?php foreach (ModuleManager::getInstance()->getParserModules(false) as $module): ?>
                        <div class="cegg-checkbox">
                            <label><input <?php if(in_array($module->getId(), $item['required_modules'])) echo 'checked'; ?> value="<?php echo esc_attr($module->getId()); ?>" type="checkbox" name="item[required_modules][]" /><?php echo $module->getName(); ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="description">
                    <?php _e('Пост опубликован не будет, если результаты для этих модулей не найдены.', 'content-egg'); ?>
                </p>                
            </td>
        </tr>         
        
        <tr class="form-field">
            <th valign="top" scope="row">
                <label for="autoupdate_modules"><?php _e('Автоматическое обновление', 'content-egg'); ?></label>
            </th>
            <td>                
                <div class="cegg-checkboxgroup">
                    <?php foreach (ModuleManager::getInstance()->getAffiliateParsers(false) as $module): ?>
                        <div class="cegg-checkbox">
                            <label><input <?php if(in_array($module->getId(), $item['autoupdate_modules'])) echo 'checked'; ?> value="<?php echo esc_attr($module->getId()); ?>" type="checkbox" name="item[autoupdate_modules][]" /><?php echo $module->getName(); ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="description">
                    <?php _e('Для выбранных модулей текущее ключевое слово будет задано как ключевое слово для автообновления. Выдача модуля будет переодически обновляться в соотвествии с настройкой времени жизни кэша.', 'content-egg'); ?>
                </p>                
            </td>
        </tr>         

    </tbody>
</table>
