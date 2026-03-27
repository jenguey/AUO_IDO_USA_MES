<?php
// 此檔案現在是 index.php，前端介面
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>物料庫存查詢 | Material Inventory Query</title>
    <link href="/css/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">
    <div class="bg-white p-8 rounded-lg shadow-xl w-full max-w-lg">
        <h1 class="text-3xl font-bold mb-8 text-gray-800 text-center">物料庫存查詢 | Material Inventory Query</h1>
        
        <form action="query.php" method="post">
            
            <div class="mb-4 hidden">
                <label for="stock_type" class="block text-sm font-medium text-gray-700 mb-1">
                    庫存類型 | Stock Type:
                </label>
                <input type="hidden" name="stock_type" id="stock_type" value="STOCK">
            </div>
            
            <div class="mb-4">
                <label for="mtrl_type" class="block text-sm font-medium text-gray-700 mb-1">
                    材料類型 | Material Type:
                </label>
                <select name="mtrl_type" id="mtrl_type" 
                        class="mt-1 block w-full pl-3 pr-10 py-2 text-base border-gray-300 focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm rounded-md border">
                    <option value="">請選擇材料類型 | Select Material Type</option>
                </select>
            </div>
            
            <div class="mb-6">
                <label for="vendor" class="block text-sm font-medium text-gray-700 mb-1">
                    廠商 | Vendor:
                </label>
                <select name="vendor" id="vendor" 
                        class="mt-1 block w-full pl-3 pr-10 py-2 text-base border-gray-300 focus:outline-none focus:ring-indigo-500 focus:border-indigo-500 sm:text-sm rounded-md border" disabled>
                    <option value="">請選擇廠商 | Select Vendor</option>
                </select>
            </div>
            
            <div class="flex justify-center space-x-4">
                <button type="submit" 
                        class="w-full flex-1 inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                    查詢 | Query
                </button>
                <button type="reset" 
                        class="w-full flex-1 inline-flex justify-center py-2 px-4 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                    重置 | Reset
                </button>
            </div>
        </form>
    </div>

    <script src="script.js"></script>
</body>
</html>