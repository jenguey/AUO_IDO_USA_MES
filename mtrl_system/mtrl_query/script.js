document.addEventListener('DOMContentLoaded', function() {
    // 庫存類型固定為 'STOCK'，不需要 DOM 元素
    const MTRL_TYPES_URL = 'get_mtrl_types.php'; 
    
    const mtrlTypeSelect = document.getElementById('mtrl_type');
    const vendorSelect = document.getElementById('vendor');
    
    // 預設禁用廠商選單
    vendorSelect.disabled = true;

    // --- 函式: 重置和填充選單 ---
    
    /**
     * 重置並禁用下拉選單
     * @param {HTMLElement} selectElement - 要重置的 <select> 元素
     * @param {string} defaultText - 預設選項文字 (中英文)
     * @param {boolean} [disable=true] - 是否禁用選單
     */
    function resetAndPopulateSelect(selectElement, defaultText, disable = true) {
        selectElement.innerHTML = `<option value="">${defaultText}</option>`;
        selectElement.disabled = disable;
    }

    // --- 啟動時: 獲取材料類型 (固定 STOCK) ---

    // 啟動時自動載入材料類型
    fetch(MTRL_TYPES_URL)
        .then(response => response.json())
        .then(data => {
            if (data && data.length > 0 && !data.error) {
                data.forEach(item => {
                    mtrlTypeSelect.insertAdjacentHTML('beforeend', `<option value="${item}">${item}</option>`);
                });
                // 成功載入後啟用材料類型選單 (預設是啟用的，但這是最佳實踐)
                mtrlTypeSelect.disabled = false;
            } else {
                mtrlTypeSelect.disabled = true;
                mtrlTypeSelect.innerHTML = `<option value="">無材料類型或載入失敗 | No Material Types or Load Failed</option>`;
            }
        })
        .catch(error => {
            console.error('Error fetching initial material types:', error);
            mtrlTypeSelect.disabled = true;
            mtrlTypeSelect.innerHTML = `<option value="">載入失敗 | Load Failed</option>`;
        });
    
    // --- 監聽材料類型選擇變化 ---
    mtrlTypeSelect.addEventListener('change', function() {
        const mtrlType = this.value;
        
        // 選擇材料類型時，重置廠商選單
        resetAndPopulateSelect(vendorSelect, '請選擇廠商 | Select Vendor');

        if(mtrlType) {
            // 發送 AJAX 請求獲取對應的廠商 (固定 stock_type=STOCK)
            fetch(`get_vendors.php?mtrl_type=${encodeURIComponent(mtrlType)}`)
                .then(response => response.json())
                .then(data => {
                    
                    if (data && data.length > 0 && !data.error) {
                        data.forEach(item => {
                            vendorSelect.insertAdjacentHTML('beforeend', `<option value="${item}">${item}</option>`);
                        });
                        // 填充完成後啟用
                        vendorSelect.disabled = false;
                    }
                })
                .catch(error => {
                    console.error('Error fetching vendors:', error);
                    alert('獲取廠商失敗 | Failed to fetch vendors.');
                });
        }
    });

    // --- 處理重置按鈕 ---
    document.querySelector('button[type="reset"]').addEventListener('click', function() {
        // 重置時，僅重置廠商選單到禁用狀態，材料類型選單保持已載入狀態
        setTimeout(() => {
            resetAndPopulateSelect(vendorSelect, '請選擇廠商 | Select Vendor');
        }, 50);
    });
});